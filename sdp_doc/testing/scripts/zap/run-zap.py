"""Run one ZAP Automation Framework plan with its placeholders filled in.

    python run-zap.py <plan.yaml> <target> <report dir> <report name> [options]
      --start PATH            first page for the spider (default: login)
      --minutes N             spider time limit (default 5)
      --active-minutes N      active scan time limit (active-local.yaml only, default 60)
      --basic-auth-file F     staging: the site's basic auth (user:pass), read here, never printed
      --login-csv F --login-email E   staging: sign in as E with the password from the demo CSV
      --login-email E --login-password P   local: invented accounts only

The filled plan holds a session cookie and the basic auth header, so it is written to a temporary
folder and deleted when ZAP finishes. Nothing secret is printed or kept.
"""
import argparse, base64, certifi, csv, http.cookiejar, os, re, shutil, subprocess, sys, ssl, tempfile, urllib.parse, urllib.request

ZAP = 'D:/SDP/tools/zap/ZAP_2.17.1'
JAVA = 'C:/Program Files/Eclipse Adoptium/jdk-17.0.5.8-hotspot/bin/java.exe'

ap = argparse.ArgumentParser()
ap.add_argument('plan'); ap.add_argument('target'); ap.add_argument('report_dir'); ap.add_argument('report_name')
ap.add_argument('--start', default='login'); ap.add_argument('--minutes', default='5'); ap.add_argument('--active-minutes', default='60')
ap.add_argument('--basic-auth-file'); ap.add_argument('--login-csv'); ap.add_argument('--login-email'); ap.add_argument('--login-password')
a = ap.parse_args()
target = a.target.rstrip('/')

auth = ''
if a.basic_auth_file:
    auth = 'Basic ' + base64.b64encode(open(a.basic_auth_file, encoding='utf-8').read().strip().encode()).decode()

cookie = ''
if a.login_email:
    password = a.login_password
    if a.login_csv:
        for row in csv.DictReader(open(a.login_csv, encoding='utf-8')):
            if row['email'] == a.login_email:
                password = row['password']
    if not password:
        sys.exit('no password for the sign-in account')
    jar = http.cookiejar.CookieJar()
    # certifi's roots: this PC's default store builds staging's Let's Encrypt chain through an expired cross-sign.
    tls = urllib.request.HTTPSHandler(context=ssl.create_default_context(cafile=certifi.where()))
    opener = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(jar), tls)
    headers = {'User-Agent': 'ISMS ZAP baseline (sign-in)'}
    if auth:
        headers['Authorization'] = auth
    page = opener.open(urllib.request.Request(target + '/login', headers=headers), timeout=60).read().decode('utf-8', 'replace')
    if re.search('checking your browser', page, re.I):
        sys.exit('the host answered with its browser check: stop (no scan run)')
    token = re.search(r'name="_token" value="([^"]+)"', page) or re.search(r'name="csrf-token" content="([^"]+)"', page)
    body = urllib.parse.urlencode({'_token': token.group(1), 'email': a.login_email, 'password': password}).encode()
    res = opener.open(urllib.request.Request(target + '/login', data=body, headers=headers), timeout=60)
    if '/login' in res.geturl() or '/set-password' in res.geturl():
        sys.exit('sign-in failed: stop (no scan run)')
    cookie = '; '.join(f'{c.name}={c.value}' for c in jar)
    print(f'signed in as {a.login_email}; landed on {urllib.parse.urlparse(res.geturl()).path}')

plan = open(a.plan, encoding='utf-8').read()
# Drop a replacer rule whose value is empty, rather than send an empty header.
for name, value in (('Basic auth (staging)', auth), ('Signed-in session', cookie)):
    if not value:
        plan = re.sub(r'      - description: "' + re.escape(name) + r'"\n(?:        .*\n)+?        replacementString: "__[A-Z]+__"\n', '', plan)
if 'replacementString' not in plan:
    plan = re.sub(r'  - type: replacer\n    rules:\n', '', plan)
os.makedirs(a.report_dir, exist_ok=True)
fill = {'__TARGET__': target, '__START__': a.start, '__MINUTES__': a.minutes, '__ACTIVE_MINUTES__': a.active_minutes,
        '__AUTH__': auth, '__COOKIE__': cookie, '__REPORT_DIR__': os.path.abspath(a.report_dir).replace('\\', '/'), '__REPORT_NAME__': a.report_name}
for k, v in fill.items():
    plan = plan.replace(k, v)

work = tempfile.mkdtemp(prefix='zap-')
try:
    path = os.path.join(work, 'plan.yaml')
    with open(path, 'w', encoding='utf-8') as f:
        f.write(plan)
    os.chmod(path, 0o600)
    cmd = [JAVA, '-Xmx2g', '-jar', f'{ZAP}/zap-2.17.1.jar', '-cmd', '-dir', os.path.join(work, 'home'), '-autorun', path]
    proc = subprocess.run(cmd, cwd=ZAP, capture_output=True, text=True, encoding='utf-8', errors='replace')
    log = proc.stdout + proc.stderr
    for secret in (auth, cookie, auth.replace('Basic ', '')):
        if secret:
            log = log.replace(secret, '***')
    with open(os.path.join(a.report_dir, a.report_name + '.log'), 'w', encoding='utf-8') as f:
        f.write(log)
    print('\n'.join(log.strip().splitlines()[-15:]))
    print('zap exit', proc.returncode)
finally:
    shutil.rmtree(work, ignore_errors=True)
