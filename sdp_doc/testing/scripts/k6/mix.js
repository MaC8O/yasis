// k6 load scenarios for ISMS: a realistic mix of roles.
//
//   PROFILE=smoke|load|stress|staging  (numbers below)
//   BASE=http://127.0.0.1:8081          (local copy) or https://isms.morgan-dev.site (staging)
//   FIXTURE=<load-fixture.json>         local: written by scale-up.php (invented accounts, password "password")
//   STAGING_CSV=<demo password CSV>     staging: read at start, never printed or written anywhere
//   BASIC_AUTH_FILE=<user:pass file>    staging: the site's basic auth, read the same way
//
// Each virtual user signs in once with a correct password and keeps its session, so the load
// itself never produces a failed sign-in (the app throttles failures only). On staging every
// request is a page view (GET); local runs also save marks and attendance.

import http from 'k6/http';
import { check, sleep } from 'k6';
import { Rate, Counter } from 'k6/metrics';
import encoding from 'k6/encoding';
import exec from 'k6/execution';

const BASE = __ENV.BASE || 'http://127.0.0.1:8081';
const PROFILE = __ENV.PROFILE || 'smoke';
const STAGING = PROFILE === 'staging';

const challenge = new Rate('challenge_page');   // the host's "Checking your browser" page
const lostSession = new Rate('lost_session');   // sent back to /login mid-session
const loginFailed = new Counter('login_failed');
const lockoutEvents = new Counter('lockout_events');

// ---------------------------------------------------------------- accounts
let fx = null;
let staging = null;
let basicHeader = null;
if (STAGING) {
  const rows = open(__ENV.STAGING_CSV).trim().split(/\r?\n/).slice(1).map((l) => { const [email, status, roles, ...p] = l.split(','); return { email, status, roles, password: p.join(',') }; });
  const active = rows.filter((r) => r.status === 'Active');
  const by = (role) => active.filter((r) => r.roles === role);
  staging = { teacher: by('teacher'), guardian: by('guardian'), student: by('student'), registrar: by('registrar'),
    staff: [...by('admin'), ...by('principal'), ...by('vp_academic')] };
  const [u, ...p] = open(__ENV.BASIC_AUTH_FILE).trim().split(':');
  basicHeader = 'Basic ' + encoding.b64encode(`${u}:${p.join(':')}`);
} else {
  fx = JSON.parse(open(__ENV.FIXTURE));
}

// ---------------------------------------------------------------- profiles
const WEIGHTS = { teacher: 0.40, parent: 0.35, registrar: 0.10, student: 0.10, staff: 0.05 };
const steps = (levels, ramp, hold) => levels.flatMap((n) => [{ duration: ramp, target: n }, { duration: hold, target: n }]);
const PROFILES = {
  smoke: { stages: [{ duration: '20s', target: 10 }, { duration: '40s', target: 10 }], think: [1, 2] },
  load: { stages: [...steps([10, 25, 50, 100, 150, 200], '1m', '3m'), { duration: '1m', target: 0 }], think: [3, 8] },
  stress: { stages: [...steps([25, 50, 75, 100, 125, 150, 175, 200, 225, 250, 275, 300, 325, 350, 375, 400], '30s', '90s'), { duration: '1m', target: 0 }], think: [1, 1] },
  staging: { stages: [{ duration: '1m', target: 25 }, { duration: '3m', target: 25 }, { duration: '1m', target: 0 }], think: [5, 10] },
  // Local, before each run: every page once, one user at a time, so Blade views are compiled before
  // the load starts (on Windows two processes compiling the same view at once can fail: see
  // environment-notes.md). Not part of the results.
  warmup: { stages: [], think: [0, 0] },
};
const P = PROFILES[PROFILE];
const scaled = (w) => P.stages.map((s) => ({ duration: s.duration, target: Math.max(s.target === 0 ? 0 : 1, Math.round(s.target * w)) }));
const scenarios = {};
if (PROFILE === 'warmup') {
  // One after another: each scenario starts once the one before has certainly finished.
  Object.keys(WEIGHTS).forEach((role, i) => {
    scenarios[role] = { executor: 'per-vu-iterations', exec: role, vus: 1, iterations: role === 'staff' ? 1 : 2, startTime: `${i * 45}s`, maxDuration: '40s' };
  });
  ['principal', 'vp_academic'].forEach((r, i) => {
    scenarios[`staff_${r}`] = { executor: 'per-vu-iterations', exec: 'staff', vus: 1, iterations: 1, startTime: `${(5 + i) * 45}s`, maxDuration: '40s', env: { STAFF_ROLE: r } };
  });
} else {
  for (const [role, w] of Object.entries(WEIGHTS)) {
    scenarios[role] = { executor: 'ramping-vus', exec: role, startVUs: 0, stages: scaled(w), gracefulRampDown: '20s', gracefulStop: '30s' };
  }
}
if (PROFILE === 'load') {
  // During the 100-user hold (12m to 16m): one extra user tries wrong passwords (local only).
  scenarios.lockout = { executor: 'per-vu-iterations', exec: 'lockout', vus: 1, iterations: 1, startTime: '13m30s', maxDuration: '3m' };
}

export const options = {
  scenarios,
  noCookiesReset: true,          // keep each user's session between iterations
  discardResponseBodies: false,
  insecureSkipTLSVerify: false,
  userAgent: 'k6 ISMS load test',
  summaryTrendStats: ['avg', 'min', 'med', 'p(90)', 'p(95)', 'p(99)', 'max'],
  thresholds: PROFILE === 'warmup' ? {} : PROFILE === 'stress'
    ? { http_req_failed: [{ threshold: 'rate<0.05', abortOnFail: true, delayAbortEval: '2m' }] }
    : { http_req_failed: ['rate<0.01'], 'http_req_duration{kind:page}': ['p(95)<2000'] },
};

// ---------------------------------------------------------------- helpers
const think = () => sleep(P.think[0] + Math.random() * (P.think[1] - P.think[0]));
const params = (name, extra = {}) => ({ tags: { name, kind: extra.kind || 'page' }, headers: Object.assign(basicHeader ? { Authorization: basicHeader } : {}, extra.headers || {}), redirects: 5, timeout: '60s' });
const tokenOf = (res) => { const m = /name="csrf-token" content="([^"]+)"/.exec(res.body || '') || /name="_token" value="([^"]+)"/.exec(res.body || ''); return m ? m[1] : null; };

function page(path, name) {
  const res = http.get(BASE + path, params(name));
  const body = res.body || '';
  const isChallenge = /checking your browser/i.test(body);
  const lost = res.url.includes('/login') && !path.startsWith('/login');
  challenge.add(isChallenge);
  lostSession.add(lost);
  check(res, { [`${name} 200`]: (r) => r.status === 200 && !isChallenge && !lost });
  return res;
}

const state = {}; // per VU: { token, who }
function signIn(login, password) {
  const form = http.get(BASE + '/login', params('login page'));
  const token = tokenOf(form);
  const res = http.post(BASE + '/login', { _token: token, email: login, password }, params('sign in', { kind: 'login' }));
  const ok = res.status === 200 && !res.url.includes('/login') && !res.url.includes('/set-password');
  if (!ok) loginFailed.add(1);
  check(res, { 'signed in': () => ok });
  return ok ? tokenOf(res) || token : null;
}
function ensure(role, pickAccount) {
  if (state.token) return true;
  const acct = pickAccount();
  state.who = acct;
  state.token = signIn(acct.login, acct.password);
  if (!state.token) { sleep(5); return false; }
  return true;
}
const vuIndex = () => exec.vu.idInTest;
const pick = (list, i) => list[i % list.length];

// ---------------------------------------------------------------- roles
export function teacher() {
  const ok = ensure('teacher', () => STAGING
    ? { login: pick(staging.teacher, vuIndex()).email, password: pick(staging.teacher, vuIndex()).password }
    : (() => { const t = pick(fx.teachers, vuIndex()); return { login: t.login, password: fx.password, items: t.items }; })());
  if (!ok) return;
  page('/teacher/dashboard', 'teacher dashboard'); think();
  if (STAGING) {
    page('/teacher/gradebook', 'teacher gradebook'); think();
    page('/teacher/attendance', 'teacher attendance'); think();
    page('/teacher/classes', 'teacher classes'); think();
    return;
  }
  const item = pick(state.who.items, exec.vu.iterationInScenario);
  const gb = page(`/teacher/gradebook?section=${item.section_id}&subject=${item.subject_id}&term=${item.term_id}`, 'teacher gradebook'); think();
  const scores = {};
  for (const sid of item.roster) scores[`scores[${item.assessment_id}][${sid}]`] = String(Math.floor(Math.random() * (item.max + 1)));
  const save = http.post(BASE + '/teacher/gradebook/scores', Object.assign({ _token: tokenOf(gb) || state.token, section_id: item.section_id, subject_id: item.subject_id, term_id: item.term_id }, scores), params('teacher save marks', { kind: 'write' }));
  check(save, { 'marks saved': (r) => r.status === 200 && /Gradebook saved/.test(r.body || '') });
  think();
  const att = fx.attendance.find((a) => a.login === state.who.login);
  if (att) {
    const ap = page(`/teacher/attendance?section=${att.section_id}`, 'teacher attendance'); think();
    const rows = {};
    att.roster.forEach((sid, i) => { rows[`statuses[${i}][student_id]`] = String(sid); rows[`statuses[${i}][status]`] = 'Present'; });
    const today = new Date(Date.now() + 6.5 * 3600 * 1000).toISOString().slice(0, 10); // Yangon date
    const r = http.post(BASE + '/teacher/attendance', Object.assign({ _token: tokenOf(ap) || state.token, section_id: att.section_id, term_id: att.term_id, attendance_date: today }, rows), params('teacher save attendance', { kind: 'write' }));
    check(r, { 'attendance saved': (x) => x.status === 200 && !x.url.includes('/login') });
    think();
  } else {
    page('/teacher/attendance', 'teacher attendance'); think();
  }
}

export function parent() {
  const ok = ensure('parent', () => STAGING
    ? { login: staging.guardian[0].email, password: staging.guardian[0].password }
    : (() => { const g = pick(fx.guardians, vuIndex()); return { login: g.login, password: fx.password, children: g.children }; })());
  if (!ok) return;
  const child = STAGING ? '' : `child=${pick(state.who.children, exec.vu.iterationInScenario)}`;
  const t3 = STAGING ? '' : `&term=${fx.terms.term3}`;
  page('/guardian/dashboard' + (child ? `?${child}` : ''), 'parent dashboard'); think();
  page(`/guardian/grades?${child}${t3}`, 'parent results'); think();
  page(`/guardian/attendance?${child}`, 'parent attendance'); think();
  page(`/guardian/fees?${child}`, 'parent fees'); think();
  if (exec.vu.iterationInScenario % 2 === 0) { page(`/guardian/fees/statement?${child}`, 'parent fee statement'); think(); }
  page('/guardian/notices', 'parent notices'); think();
}

export function registrar() {
  const ok = ensure('registrar', () => STAGING
    ? { login: staging.registrar[0].email, password: staging.registrar[0].password }
    : { login: fx.staff.registrar, password: fx.password });
  if (!ok) return;
  page('/registrar/dashboard', 'registrar dashboard'); think();
  const q = ['Aung', 'Naw', 'Htoo', 'Win', 'Min', 'Su'][Math.floor(Math.random() * 6)];
  page(`/registrar/students?search=${q}`, 'registrar student search'); think();
  const id = STAGING ? 1 + Math.floor(Math.random() * 70) : pick(fx.student_ids, Math.floor(Math.random() * 100000));
  page(`/registrar/students/${id}`, 'registrar student page'); think();
  page('/registrar/guardians', 'registrar guardians'); think();
}

export function student() {
  const ok = ensure('student', () => STAGING
    ? { login: staging.student[0].email, password: staging.student[0].password }
    : { login: pick(fx.students, vuIndex()), password: fx.password });
  if (!ok) return;
  page('/student/dashboard', 'student dashboard'); think();
  page('/student/grades' + (STAGING ? '' : `?term=${fx.terms.term3}`), 'student results'); think();
  page('/student/attendance', 'student attendance'); think();
}

export function staff() {
  const list = STAGING ? staging.staff.map((s) => ({ login: s.email, password: s.password, role: s.roles }))
    : [{ login: fx.staff.admin, role: 'admin' }, { login: fx.staff.principal, role: 'principal' }, { login: fx.staff.vp, role: 'vp_academic' }].map((s) => Object.assign(s, { password: fx.password }));
  const ok = ensure('staff', () => (__ENV.STAFF_ROLE ? list.find((s) => s.role === __ENV.STAFF_ROLE) : null) || pick(list, vuIndex()));
  if (!ok) return;
  const home = { admin: '/admin/dashboard', principal: '/principal/dashboard', vp_academic: '/vp_academic/dashboard' }[state.who.role] || '/dashboard';
  page(home, `${state.who.role} dashboard`); think();
  if (state.who.role === 'admin') { page('/admin/audit-logs', 'admin audit log'); think(); }
  if (state.who.role === 'admin') { page('/admin/users', 'admin users'); think(); }
}

// Local only: wrong passwords during the 100-user hold, to show the lockout and the per-IP limit
// work under load. Uses its own account and made-up names, never a load-test account.
export function lockout() {
  const attempt = (login, label) => {
    const form = http.get(BASE + '/login', params('lockout login page', { kind: 'lockout' }));
    const r = http.post(BASE + '/login', { _token: tokenOf(form), email: login, password: 'wrong-password' }, params('lockout attempt', { kind: 'lockout' }));
    const body = r.body || '';
    const what = /temporarily locked/i.test(body) ? 'account locked' : /from this network/i.test(body) ? 'ip throttled'
      : /for this e-mail, phone number or student ID/i.test(body) ? 'name throttled' : /credentials|do not match|incorrect|invalid/i.test(body) ? 'wrong password' : `other (${r.status})`;
    lockoutEvents.add(1, { what, label });
    console.log(`lockout check: ${label} -> ${what}`);
    return what;
  };
  for (let i = 1; i <= 6; i++) attempt(fx.lockout_account, `account attempt ${i}`);
  for (let i = 1; i <= 20; i++) attempt(`unknown-${i}@load.invalid`, `unknown name ${i}`);
}
