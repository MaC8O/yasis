# ZAP by Checkmarx Scanning Report

ZAP by [Checkmarx](https://checkmarx.com/).


## Summary of Alerts

| Risk Level | Number of Alerts |
| --- | --- |
| High | 1 |
| Medium | 4 |
| Low | 5 |
| Informational | 4 |




## Insights

| Level | Reason | Site | Description | Statistic |
| --- | --- | --- | --- | --- |
| Low | Warning |  | ZAP errors logged - see the zap.log file for details | 2    |
| Low | Warning |  | ZAP warnings logged - see the zap.log file for details | 1    |
| Info | Informational | https://isms.morgan-dev.site | Percentage of responses with status code 2xx | 92 % |
| Info | Informational | https://isms.morgan-dev.site | Percentage of responses with status code 3xx | 5 % |
| Info | Informational | https://isms.morgan-dev.site | Percentage of responses with status code 4xx | 1 % |
| Info | Informational | https://isms.morgan-dev.site | Percentage of endpoints with content type application/x-javascript | 4 % |
| Info | Informational | https://isms.morgan-dev.site | Percentage of endpoints with content type text/css | 4 % |
| Info | Informational | https://isms.morgan-dev.site | Percentage of endpoints with content type text/html | 89 % |
| Info | Informational | https://isms.morgan-dev.site | Percentage of endpoints with content type text/plain | 2 % |
| Info | Informational | https://isms.morgan-dev.site | Percentage of endpoints with method GET | 100 % |
| Info | Informational | https://isms.morgan-dev.site | Count of total endpoints | 46    |
| Info | Informational | https://isms.morgan-dev.site | Percentage of slow responses | 98 % |







## Alerts

| Name | Risk Level | Number of Instances |
| --- | --- | --- |
| PHP Version with Known Vulnerabilities | High | 1 |
| CSP: script-src unsafe-eval | Medium | 3 |
| CSP: script-src unsafe-inline | Medium | 3 |
| CSP: style-src unsafe-inline | Medium | 3 |
| Missing Anti-clickjacking Header | Medium | 1 |
| Big Redirect Detected (Potential Sensitive Information Leak) | Low | 3 |
| Cookie No HttpOnly Flag | Low | Systemic |
| Server Leaks Information via "X-Powered-By" HTTP Response Header Field(s) | Low | Systemic |
| Strict-Transport-Security Header Not Set | Low | Systemic |
| X-Content-Type-Options Header Missing | Low | Systemic |
| Information Disclosure - Suspicious Comments | Informational | 2 |
| Re-examine Cache-control Directives | Informational | Systemic |
| Session Management Response Identified | Informational | 10 |
| User Controllable HTML Element Attribute (Potential XSS) | Informational | 1 |




## Alert Detail



### [ PHP Version with Known Vulnerabilities ](https://www.zaproxy.org/docs/alerts/20020/)



##### High (Low)

### Description

The server disclosed the version of a server side technology it is running via an HTTP response header, and that version is affected by known vulnerabilities. The version, header and vulnerabilities, listed by severity, are given in the other info. See the references for the details of each.
Note that some distributions backport security fixes without changing the version number, so check whether the fixes have actually been applied before reporting these as confirmed.

* URL: https://isms.morgan-dev.site/sitemap.xml
  * Node Name: `https://isms.morgan-dev.site/sitemap.xml`
  * Method: `GET`
  * Parameter: ``
  * Attack: ``
  * Evidence: `PHP/8.3.37`
  * Other Info: `The server disclosed that it is running PHP version 8.3.37 via the "x-powered-by" HTTP response header.

3 known vulnerabilities: 0 critical, 2 high, 1 medium, 0 low.

The version disclosed is older than any version listed in the advisories, so it is assumed to be affected because older, end-of-life release branches rarely receive fixes.

High: CVE-2026-17544, CVE-2026-7263

Medium: CVE-2026-6104`


Instances: 1

### Solution

Upgrade PHP to a supported version which includes fixes for the listed vulnerabilities. Also configure the server not to disclose the PHP version, e.g. by setting "expose_php = Off" in php.ini and suppressing version details in the "Server" header.

### Reference


* [ https://www.php.net/supported-versions.php ](https://www.php.net/supported-versions.php)
* [ https://github.com/php/php-src/security/advisories ](https://github.com/php/php-src/security/advisories)
* [ https://www.zaproxy.org/docs/desktop/addons/passive-scan-rules/php-known-vulnerabilities/#cve-2026-17544 ](https://www.zaproxy.org/docs/desktop/addons/passive-scan-rules/php-known-vulnerabilities/#cve-2026-17544)
* [ https://www.zaproxy.org/docs/desktop/addons/passive-scan-rules/php-known-vulnerabilities/#cve-2026-7263 ](https://www.zaproxy.org/docs/desktop/addons/passive-scan-rules/php-known-vulnerabilities/#cve-2026-7263)
* [ https://www.zaproxy.org/docs/desktop/addons/passive-scan-rules/php-known-vulnerabilities/#cve-2026-6104 ](https://www.zaproxy.org/docs/desktop/addons/passive-scan-rules/php-known-vulnerabilities/#cve-2026-6104)


#### CWE Id: [ 1395 ](https://cwe.mitre.org/data/definitions/1395.html)


#### WASC Id: 13

#### Source ID: 3

### [ CSP: script-src unsafe-eval ](https://www.zaproxy.org/docs/alerts/10055/)



##### Medium (High)

### Description

Content Security Policy (CSP) is an added layer of security that helps to detect and mitigate certain types of attacks. Including (but not limited to) Cross Site Scripting (XSS), and data injection attacks. These attacks are used for everything from data theft to site defacement or distribution of malware. CSP provides a set of standard HTTP headers that allow website owners to declare approved sources of content that browsers should be allowed to load on that page — covered types are JavaScript, CSS, HTML frames, fonts, images and embeddable objects such as Java applets, ActiveX, audio and video files.

* URL: https://isms.morgan-dev.site
  * Node Name: `https://isms.morgan-dev.site`
  * Method: `GET`
  * Parameter: `content-security-policy`
  * Attack: ``
  * Evidence: `default-src 'self'; script-src 'self' 'unsafe-inline' 'unsafe-eval'; style-src 'self' 'unsafe-inline'; img-src 'self' data:; font-src 'self'; connect-src 'self'; object-src 'none'; base-uri 'self'; form-action 'self'; frame-ancestors 'self'`
  * Other Info: `script-src includes unsafe-eval.
The response contained 2 Content-Security-Policy policies (header and/or meta). They were analyzed together using browser-style intersection (a resource is allowed only if every policy allows it):
default-src 'self'; script-src 'self' 'unsafe-inline' 'unsafe-eval'; style-src 'self' 'unsafe-inline'; img-src 'self' data:; font-src 'self'; connect-src 'self'; object-src 'none'; base-uri 'self'; form-action 'self'; frame-ancestors 'self'
upgrade-insecure-requests`
* URL: https://isms.morgan-dev.site/sitemap.xml
  * Node Name: `https://isms.morgan-dev.site/sitemap.xml`
  * Method: `GET`
  * Parameter: `content-security-policy`
  * Attack: ``
  * Evidence: `default-src 'self'; script-src 'self' 'unsafe-inline' 'unsafe-eval'; style-src 'self' 'unsafe-inline'; img-src 'self' data:; font-src 'self'; connect-src 'self'; object-src 'none'; base-uri 'self'; form-action 'self'; frame-ancestors 'self'`
  * Other Info: `script-src includes unsafe-eval.
The response contained 2 Content-Security-Policy policies (header and/or meta). They were analyzed together using browser-style intersection (a resource is allowed only if every policy allows it):
default-src 'self'; script-src 'self' 'unsafe-inline' 'unsafe-eval'; style-src 'self' 'unsafe-inline'; img-src 'self' data:; font-src 'self'; connect-src 'self'; object-src 'none'; base-uri 'self'; form-action 'self'; frame-ancestors 'self'
upgrade-insecure-requests`
* URL: https://isms.morgan-dev.site/teacher/dashboard
  * Node Name: `https://isms.morgan-dev.site/teacher/dashboard`
  * Method: `GET`
  * Parameter: `content-security-policy`
  * Attack: ``
  * Evidence: `default-src 'self'; script-src 'self' 'unsafe-inline' 'unsafe-eval'; style-src 'self' 'unsafe-inline'; img-src 'self' data:; font-src 'self'; connect-src 'self'; object-src 'none'; base-uri 'self'; form-action 'self'; frame-ancestors 'self'`
  * Other Info: `script-src includes unsafe-eval.
The response contained 2 Content-Security-Policy policies (header and/or meta). They were analyzed together using browser-style intersection (a resource is allowed only if every policy allows it):
default-src 'self'; script-src 'self' 'unsafe-inline' 'unsafe-eval'; style-src 'self' 'unsafe-inline'; img-src 'self' data:; font-src 'self'; connect-src 'self'; object-src 'none'; base-uri 'self'; form-action 'self'; frame-ancestors 'self'
upgrade-insecure-requests`


Instances: 3

### Solution

Ensure that your web server, application server, load balancer, etc. is properly configured to set the Content-Security-Policy header.

### Reference


* [ https://www.w3.org/TR/CSP/ ](https://www.w3.org/TR/CSP/)
* [ https://caniuse.com/#search=content+security+policy ](https://caniuse.com/#search=content+security+policy)
* [ https://content-security-policy.com/ ](https://content-security-policy.com/)
* [ https://github.com/HtmlUnit/htmlunit-csp ](https://github.com/HtmlUnit/htmlunit-csp)
* [ https://web.dev/articles/csp#resource-options ](https://web.dev/articles/csp#resource-options)


#### CWE Id: [ 693 ](https://cwe.mitre.org/data/definitions/693.html)


#### WASC Id: 15

#### Source ID: 3

### [ CSP: script-src unsafe-inline ](https://www.zaproxy.org/docs/alerts/10055/)



##### Medium (High)

### Description

Content Security Policy (CSP) is an added layer of security that helps to detect and mitigate certain types of attacks. Including (but not limited to) Cross Site Scripting (XSS), and data injection attacks. These attacks are used for everything from data theft to site defacement or distribution of malware. CSP provides a set of standard HTTP headers that allow website owners to declare approved sources of content that browsers should be allowed to load on that page — covered types are JavaScript, CSS, HTML frames, fonts, images and embeddable objects such as Java applets, ActiveX, audio and video files.

* URL: https://isms.morgan-dev.site
  * Node Name: `https://isms.morgan-dev.site`
  * Method: `GET`
  * Parameter: `content-security-policy`
  * Attack: ``
  * Evidence: `default-src 'self'; script-src 'self' 'unsafe-inline' 'unsafe-eval'; style-src 'self' 'unsafe-inline'; img-src 'self' data:; font-src 'self'; connect-src 'self'; object-src 'none'; base-uri 'self'; form-action 'self'; frame-ancestors 'self'`
  * Other Info: `script-src includes unsafe-inline.
The response contained 2 Content-Security-Policy policies (header and/or meta). They were analyzed together using browser-style intersection (a resource is allowed only if every policy allows it):
default-src 'self'; script-src 'self' 'unsafe-inline' 'unsafe-eval'; style-src 'self' 'unsafe-inline'; img-src 'self' data:; font-src 'self'; connect-src 'self'; object-src 'none'; base-uri 'self'; form-action 'self'; frame-ancestors 'self'
upgrade-insecure-requests`
* URL: https://isms.morgan-dev.site/sitemap.xml
  * Node Name: `https://isms.morgan-dev.site/sitemap.xml`
  * Method: `GET`
  * Parameter: `content-security-policy`
  * Attack: ``
  * Evidence: `default-src 'self'; script-src 'self' 'unsafe-inline' 'unsafe-eval'; style-src 'self' 'unsafe-inline'; img-src 'self' data:; font-src 'self'; connect-src 'self'; object-src 'none'; base-uri 'self'; form-action 'self'; frame-ancestors 'self'`
  * Other Info: `script-src includes unsafe-inline.
The response contained 2 Content-Security-Policy policies (header and/or meta). They were analyzed together using browser-style intersection (a resource is allowed only if every policy allows it):
default-src 'self'; script-src 'self' 'unsafe-inline' 'unsafe-eval'; style-src 'self' 'unsafe-inline'; img-src 'self' data:; font-src 'self'; connect-src 'self'; object-src 'none'; base-uri 'self'; form-action 'self'; frame-ancestors 'self'
upgrade-insecure-requests`
* URL: https://isms.morgan-dev.site/teacher/dashboard
  * Node Name: `https://isms.morgan-dev.site/teacher/dashboard`
  * Method: `GET`
  * Parameter: `content-security-policy`
  * Attack: ``
  * Evidence: `default-src 'self'; script-src 'self' 'unsafe-inline' 'unsafe-eval'; style-src 'self' 'unsafe-inline'; img-src 'self' data:; font-src 'self'; connect-src 'self'; object-src 'none'; base-uri 'self'; form-action 'self'; frame-ancestors 'self'`
  * Other Info: `script-src includes unsafe-inline.
The response contained 2 Content-Security-Policy policies (header and/or meta). They were analyzed together using browser-style intersection (a resource is allowed only if every policy allows it):
default-src 'self'; script-src 'self' 'unsafe-inline' 'unsafe-eval'; style-src 'self' 'unsafe-inline'; img-src 'self' data:; font-src 'self'; connect-src 'self'; object-src 'none'; base-uri 'self'; form-action 'self'; frame-ancestors 'self'
upgrade-insecure-requests`


Instances: 3

### Solution

Ensure that your web server, application server, load balancer, etc. is properly configured to set the Content-Security-Policy header.

### Reference


* [ https://www.w3.org/TR/CSP/ ](https://www.w3.org/TR/CSP/)
* [ https://caniuse.com/#search=content+security+policy ](https://caniuse.com/#search=content+security+policy)
* [ https://content-security-policy.com/ ](https://content-security-policy.com/)
* [ https://github.com/HtmlUnit/htmlunit-csp ](https://github.com/HtmlUnit/htmlunit-csp)
* [ https://web.dev/articles/csp#resource-options ](https://web.dev/articles/csp#resource-options)


#### CWE Id: [ 693 ](https://cwe.mitre.org/data/definitions/693.html)


#### WASC Id: 15

#### Source ID: 3

### [ CSP: style-src unsafe-inline ](https://www.zaproxy.org/docs/alerts/10055/)



##### Medium (High)

### Description

Content Security Policy (CSP) is an added layer of security that helps to detect and mitigate certain types of attacks. Including (but not limited to) Cross Site Scripting (XSS), and data injection attacks. These attacks are used for everything from data theft to site defacement or distribution of malware. CSP provides a set of standard HTTP headers that allow website owners to declare approved sources of content that browsers should be allowed to load on that page — covered types are JavaScript, CSS, HTML frames, fonts, images and embeddable objects such as Java applets, ActiveX, audio and video files.

* URL: https://isms.morgan-dev.site
  * Node Name: `https://isms.morgan-dev.site`
  * Method: `GET`
  * Parameter: `content-security-policy`
  * Attack: ``
  * Evidence: `default-src 'self'; script-src 'self' 'unsafe-inline' 'unsafe-eval'; style-src 'self' 'unsafe-inline'; img-src 'self' data:; font-src 'self'; connect-src 'self'; object-src 'none'; base-uri 'self'; form-action 'self'; frame-ancestors 'self'`
  * Other Info: `style-src includes unsafe-inline.
The response contained 2 Content-Security-Policy policies (header and/or meta). They were analyzed together using browser-style intersection (a resource is allowed only if every policy allows it):
default-src 'self'; script-src 'self' 'unsafe-inline' 'unsafe-eval'; style-src 'self' 'unsafe-inline'; img-src 'self' data:; font-src 'self'; connect-src 'self'; object-src 'none'; base-uri 'self'; form-action 'self'; frame-ancestors 'self'
upgrade-insecure-requests`
* URL: https://isms.morgan-dev.site/sitemap.xml
  * Node Name: `https://isms.morgan-dev.site/sitemap.xml`
  * Method: `GET`
  * Parameter: `content-security-policy`
  * Attack: ``
  * Evidence: `default-src 'self'; script-src 'self' 'unsafe-inline' 'unsafe-eval'; style-src 'self' 'unsafe-inline'; img-src 'self' data:; font-src 'self'; connect-src 'self'; object-src 'none'; base-uri 'self'; form-action 'self'; frame-ancestors 'self'`
  * Other Info: `style-src includes unsafe-inline.
The response contained 2 Content-Security-Policy policies (header and/or meta). They were analyzed together using browser-style intersection (a resource is allowed only if every policy allows it):
default-src 'self'; script-src 'self' 'unsafe-inline' 'unsafe-eval'; style-src 'self' 'unsafe-inline'; img-src 'self' data:; font-src 'self'; connect-src 'self'; object-src 'none'; base-uri 'self'; form-action 'self'; frame-ancestors 'self'
upgrade-insecure-requests`
* URL: https://isms.morgan-dev.site/teacher/dashboard
  * Node Name: `https://isms.morgan-dev.site/teacher/dashboard`
  * Method: `GET`
  * Parameter: `content-security-policy`
  * Attack: ``
  * Evidence: `default-src 'self'; script-src 'self' 'unsafe-inline' 'unsafe-eval'; style-src 'self' 'unsafe-inline'; img-src 'self' data:; font-src 'self'; connect-src 'self'; object-src 'none'; base-uri 'self'; form-action 'self'; frame-ancestors 'self'`
  * Other Info: `style-src includes unsafe-inline.
The response contained 2 Content-Security-Policy policies (header and/or meta). They were analyzed together using browser-style intersection (a resource is allowed only if every policy allows it):
default-src 'self'; script-src 'self' 'unsafe-inline' 'unsafe-eval'; style-src 'self' 'unsafe-inline'; img-src 'self' data:; font-src 'self'; connect-src 'self'; object-src 'none'; base-uri 'self'; form-action 'self'; frame-ancestors 'self'
upgrade-insecure-requests`


Instances: 3

### Solution

Ensure that your web server, application server, load balancer, etc. is properly configured to set the Content-Security-Policy header.

### Reference


* [ https://www.w3.org/TR/CSP/ ](https://www.w3.org/TR/CSP/)
* [ https://caniuse.com/#search=content+security+policy ](https://caniuse.com/#search=content+security+policy)
* [ https://content-security-policy.com/ ](https://content-security-policy.com/)
* [ https://github.com/HtmlUnit/htmlunit-csp ](https://github.com/HtmlUnit/htmlunit-csp)
* [ https://web.dev/articles/csp#resource-options ](https://web.dev/articles/csp#resource-options)


#### CWE Id: [ 693 ](https://cwe.mitre.org/data/definitions/693.html)


#### WASC Id: 15

#### Source ID: 3

### [ Missing Anti-clickjacking Header ](https://www.zaproxy.org/docs/alerts/10020/)



##### Medium (Medium)

### Description

The response does not protect against 'ClickJacking' attacks. It should include either Content-Security-Policy with 'frame-ancestors' directive or X-Frame-Options.

* URL: https://isms.morgan-dev.site/apply
  * Node Name: `https://isms.morgan-dev.site/apply`
  * Method: `GET`
  * Parameter: `x-frame-options`
  * Attack: ``
  * Evidence: ``
  * Other Info: ``


Instances: 1

### Solution

Modern Web browsers support the Content-Security-Policy and X-Frame-Options HTTP headers. Ensure one of them is set on all web pages returned by your site/app.
If you expect the page to be framed only by pages on your server (e.g. it's part of a FRAMESET) then you'll want to use SAMEORIGIN, otherwise if you never expect the page to be framed, you should use DENY. Alternatively consider implementing Content Security Policy's "frame-ancestors" directive.

### Reference


* [ https://developer.mozilla.org/en-US/docs/Web/HTTP/Reference/Headers/X-Frame-Options ](https://developer.mozilla.org/en-US/docs/Web/HTTP/Reference/Headers/X-Frame-Options)


#### CWE Id: [ 1021 ](https://cwe.mitre.org/data/definitions/1021.html)


#### WASC Id: 15

#### Source ID: 3

### [ Big Redirect Detected (Potential Sensitive Information Leak) ](https://www.zaproxy.org/docs/alerts/10044/)



##### Low (Medium)

### Description

The server has responded with a redirect that seems to provide a large response. This may indicate that although the server sent a redirect it also responded with body content (which may include sensitive details, PII, etc.).

* URL: https://isms.morgan-dev.site
  * Node Name: `https://isms.morgan-dev.site`
  * Method: `GET`
  * Parameter: ``
  * Attack: ``
  * Evidence: ``
  * Other Info: `Location header URI length: 34 [https://isms.morgan-dev.site/login].
Predicted response size: 334.
Response Body Length: 382.`
* URL: https://isms.morgan-dev.site/apply%3Flang=my
  * Node Name: `https://isms.morgan-dev.site/apply (lang)`
  * Method: `GET`
  * Parameter: ``
  * Attack: ``
  * Evidence: ``
  * Other Info: `Location header URI length: 34 [https://isms.morgan-dev.site/apply].
Predicted response size: 334.
Response Body Length: 382.`
* URL: https://isms.morgan-dev.site/login
  * Node Name: `https://isms.morgan-dev.site/login`
  * Method: `GET`
  * Parameter: ``
  * Attack: ``
  * Evidence: ``
  * Other Info: `Location header URI length: 46 [https://isms.morgan-dev.site/teacher/dashboard].
Predicted response size: 346.
Response Body Length: 430.`


Instances: 3

### Solution

Ensure that no sensitive information is leaked via redirect responses. Redirect responses should have almost no content.

### Reference



#### CWE Id: [ 201 ](https://cwe.mitre.org/data/definitions/201.html)


#### WASC Id: 13

#### Source ID: 3

### [ Cookie No HttpOnly Flag ](https://www.zaproxy.org/docs/alerts/10010/)



##### Low (Medium)

### Description

A cookie has been set without the HttpOnly flag, which means that the cookie can be accessed by JavaScript. If a malicious script can be run on this page then the cookie will be accessible and can be transmitted to another site. If this is a session cookie then session hijacking may be possible.

* URL: https://isms.morgan-dev.site
  * Node Name: `https://isms.morgan-dev.site`
  * Method: `GET`
  * Parameter: `XSRF-TOKEN`
  * Attack: ``
  * Evidence: `Set-Cookie: XSRF-TOKEN`
  * Other Info: ``
* URL: https://isms.morgan-dev.site/teacher/attendance
  * Node Name: `https://isms.morgan-dev.site/teacher/attendance`
  * Method: `GET`
  * Parameter: `XSRF-TOKEN`
  * Attack: ``
  * Evidence: `Set-Cookie: XSRF-TOKEN`
  * Other Info: ``
* URL: https://isms.morgan-dev.site/teacher/classes
  * Node Name: `https://isms.morgan-dev.site/teacher/classes`
  * Method: `GET`
  * Parameter: `XSRF-TOKEN`
  * Attack: ``
  * Evidence: `Set-Cookie: XSRF-TOKEN`
  * Other Info: ``
* URL: https://isms.morgan-dev.site/teacher/dashboard
  * Node Name: `https://isms.morgan-dev.site/teacher/dashboard`
  * Method: `GET`
  * Parameter: `XSRF-TOKEN`
  * Attack: ``
  * Evidence: `Set-Cookie: XSRF-TOKEN`
  * Other Info: ``
* URL: https://isms.morgan-dev.site/teacher/gradebook
  * Node Name: `https://isms.morgan-dev.site/teacher/gradebook`
  * Method: `GET`
  * Parameter: `XSRF-TOKEN`
  * Attack: ``
  * Evidence: `Set-Cookie: XSRF-TOKEN`
  * Other Info: ``

Instances: Systemic


### Solution

Ensure that the HttpOnly flag is set for all cookies.

### Reference


* [ https://owasp.org/www-community/HttpOnly ](https://owasp.org/www-community/HttpOnly)


#### CWE Id: [ 1004 ](https://cwe.mitre.org/data/definitions/1004.html)


#### WASC Id: 13

#### Source ID: 3

### [ Server Leaks Information via "X-Powered-By" HTTP Response Header Field(s) ](https://www.zaproxy.org/docs/alerts/10037/)



##### Low (Medium)

### Description

The web/application server is leaking information via one or more "X-Powered-By" HTTP response headers. Access to such information may facilitate attackers identifying other frameworks/components your web application is reliant upon and the vulnerabilities such components may be subject to.

* URL: https://isms.morgan-dev.site
  * Node Name: `https://isms.morgan-dev.site`
  * Method: `GET`
  * Parameter: ``
  * Attack: ``
  * Evidence: `x-powered-by: PHP/8.3.37`
  * Other Info: ``
* URL: https://isms.morgan-dev.site/lesson-plans
  * Node Name: `https://isms.morgan-dev.site/lesson-plans`
  * Method: `GET`
  * Parameter: ``
  * Attack: ``
  * Evidence: `x-powered-by: PHP/8.3.37`
  * Other Info: ``
* URL: https://isms.morgan-dev.site/sitemap.xml
  * Node Name: `https://isms.morgan-dev.site/sitemap.xml`
  * Method: `GET`
  * Parameter: ``
  * Attack: ``
  * Evidence: `x-powered-by: PHP/8.3.37`
  * Other Info: ``
* URL: https://isms.morgan-dev.site/teacher/classes
  * Node Name: `https://isms.morgan-dev.site/teacher/classes`
  * Method: `GET`
  * Parameter: ``
  * Attack: ``
  * Evidence: `x-powered-by: PHP/8.3.37`
  * Other Info: ``
* URL: https://isms.morgan-dev.site/teacher/dashboard
  * Node Name: `https://isms.morgan-dev.site/teacher/dashboard`
  * Method: `GET`
  * Parameter: ``
  * Attack: ``
  * Evidence: `x-powered-by: PHP/8.3.37`
  * Other Info: ``

Instances: Systemic


### Solution

Ensure that your web server, application server, load balancer, etc. is configured to suppress "X-Powered-By" headers.

### Reference


* [ https://owasp.org/www-project-web-security-testing-guide/v42/4-Web_Application_Security_Testing/01-Information_Gathering/08-Fingerprint_Web_Application_Framework ](https://owasp.org/www-project-web-security-testing-guide/v42/4-Web_Application_Security_Testing/01-Information_Gathering/08-Fingerprint_Web_Application_Framework)
* [ https://www.troyhunt.com/shhh-dont-let-your-response-headers/ ](https://www.troyhunt.com/shhh-dont-let-your-response-headers/)


#### CWE Id: [ 497 ](https://cwe.mitre.org/data/definitions/497.html)


#### WASC Id: 13

#### Source ID: 3

### [ Strict-Transport-Security Header Not Set ](https://www.zaproxy.org/docs/alerts/10035/)



##### Low (High)

### Description

HTTP Strict Transport Security (HSTS) is a web security policy mechanism whereby a web server declares that complying user agents (such as a web browser) are to interact with it using only secure HTTPS connections (i.e. HTTP layered over TLS/SSL). HSTS is an IETF standards track protocol and is specified in RFC 6797.

* URL: https://isms.morgan-dev.site/apply
  * Node Name: `https://isms.morgan-dev.site/apply`
  * Method: `GET`
  * Parameter: ``
  * Attack: ``
  * Evidence: ``
  * Other Info: ``
* URL: https://isms.morgan-dev.site/build/assets/app-CSRNq0ue.js
  * Node Name: `https://isms.morgan-dev.site/build/assets/app-CSRNq0ue.js`
  * Method: `GET`
  * Parameter: ``
  * Attack: ``
  * Evidence: ``
  * Other Info: ``
* URL: https://isms.morgan-dev.site/build/assets/app-DxwXXoBA.css
  * Node Name: `https://isms.morgan-dev.site/build/assets/app-DxwXXoBA.css`
  * Method: `GET`
  * Parameter: ``
  * Attack: ``
  * Evidence: ``
  * Other Info: ``
* URL: https://isms.morgan-dev.site/build/assets/apply-form-BKjFgXuy.js
  * Node Name: `https://isms.morgan-dev.site/build/assets/apply-form-BKjFgXuy.js`
  * Method: `GET`
  * Parameter: ``
  * Attack: ``
  * Evidence: ``
  * Other Info: ``
* URL: https://isms.morgan-dev.site/robots.txt
  * Node Name: `https://isms.morgan-dev.site/robots.txt`
  * Method: `GET`
  * Parameter: ``
  * Attack: ``
  * Evidence: ``
  * Other Info: ``

Instances: Systemic


### Solution

Ensure that your web server, application server, load balancer, etc. is configured to enforce Strict-Transport-Security.

### Reference


* [ https://cheatsheetseries.owasp.org/cheatsheets/HTTP_Strict_Transport_Security_Cheat_Sheet.html ](https://cheatsheetseries.owasp.org/cheatsheets/HTTP_Strict_Transport_Security_Cheat_Sheet.html)
* [ https://owasp.org/www-community/Security_Headers ](https://owasp.org/www-community/Security_Headers)
* [ https://en.wikipedia.org/wiki/HTTP_Strict_Transport_Security ](https://en.wikipedia.org/wiki/HTTP_Strict_Transport_Security)
* [ https://caniuse.com/stricttransportsecurity ](https://caniuse.com/stricttransportsecurity)
* [ https://datatracker.ietf.org/doc/html/rfc6797 ](https://datatracker.ietf.org/doc/html/rfc6797)


#### CWE Id: [ 319 ](https://cwe.mitre.org/data/definitions/319.html)


#### WASC Id: 15

#### Source ID: 3

### [ X-Content-Type-Options Header Missing ](https://www.zaproxy.org/docs/alerts/10021/)



##### Low (Medium)

### Description

The Anti-MIME-Sniffing header X-Content-Type-Options was not set to 'nosniff'. This allows older versions of Internet Explorer and Chrome to perform MIME-sniffing on the response body, potentially causing the response body to be interpreted and displayed as a content type other than the declared content type. Current (early 2014) and legacy versions of Firefox will use the declared content type (if one is set), rather than performing MIME-sniffing.

* URL: https://isms.morgan-dev.site/apply
  * Node Name: `https://isms.morgan-dev.site/apply`
  * Method: `GET`
  * Parameter: `x-content-type-options`
  * Attack: ``
  * Evidence: ``
  * Other Info: `This issue still applies to error type pages (401, 403, 500, etc.) as those pages are often still affected by injection issues, in which case there is still concern for browsers sniffing pages away from their actual content type.
At "High" threshold this scan rule will not alert on client or server error responses.`
* URL: https://isms.morgan-dev.site/build/assets/app-CSRNq0ue.js
  * Node Name: `https://isms.morgan-dev.site/build/assets/app-CSRNq0ue.js`
  * Method: `GET`
  * Parameter: `x-content-type-options`
  * Attack: ``
  * Evidence: ``
  * Other Info: `This issue still applies to error type pages (401, 403, 500, etc.) as those pages are often still affected by injection issues, in which case there is still concern for browsers sniffing pages away from their actual content type.
At "High" threshold this scan rule will not alert on client or server error responses.`
* URL: https://isms.morgan-dev.site/build/assets/app-DxwXXoBA.css
  * Node Name: `https://isms.morgan-dev.site/build/assets/app-DxwXXoBA.css`
  * Method: `GET`
  * Parameter: `x-content-type-options`
  * Attack: ``
  * Evidence: ``
  * Other Info: `This issue still applies to error type pages (401, 403, 500, etc.) as those pages are often still affected by injection issues, in which case there is still concern for browsers sniffing pages away from their actual content type.
At "High" threshold this scan rule will not alert on client or server error responses.`
* URL: https://isms.morgan-dev.site/build/assets/apply-form-BKjFgXuy.js
  * Node Name: `https://isms.morgan-dev.site/build/assets/apply-form-BKjFgXuy.js`
  * Method: `GET`
  * Parameter: `x-content-type-options`
  * Attack: ``
  * Evidence: ``
  * Other Info: `This issue still applies to error type pages (401, 403, 500, etc.) as those pages are often still affected by injection issues, in which case there is still concern for browsers sniffing pages away from their actual content type.
At "High" threshold this scan rule will not alert on client or server error responses.`
* URL: https://isms.morgan-dev.site/robots.txt
  * Node Name: `https://isms.morgan-dev.site/robots.txt`
  * Method: `GET`
  * Parameter: `x-content-type-options`
  * Attack: ``
  * Evidence: ``
  * Other Info: `This issue still applies to error type pages (401, 403, 500, etc.) as those pages are often still affected by injection issues, in which case there is still concern for browsers sniffing pages away from their actual content type.
At "High" threshold this scan rule will not alert on client or server error responses.`

Instances: Systemic


### Solution

Ensure that the application/web server sets the Content-Type header appropriately, and that it sets the X-Content-Type-Options header to 'nosniff' for all web pages.
If possible, ensure that the end user uses a standards-compliant and modern web browser that does not perform MIME-sniffing at all, or that can be directed by the web application/web server to not perform MIME-sniffing.

### Reference


* [ https://learn.microsoft.com/en-us/previous-versions/windows/internet-explorer/ie-developer/compatibility/gg622941(v=vs.85) ](https://learn.microsoft.com/en-us/previous-versions/windows/internet-explorer/ie-developer/compatibility/gg622941(v=vs.85))
* [ https://owasp.org/www-community/Security_Headers ](https://owasp.org/www-community/Security_Headers)


#### CWE Id: [ 693 ](https://cwe.mitre.org/data/definitions/693.html)


#### WASC Id: 15

#### Source ID: 3

### [ Information Disclosure - Suspicious Comments ](https://www.zaproxy.org/docs/alerts/10027/)



##### Informational (Medium)

### Description

The response appears to contain suspicious comments which may help an attacker.

* URL: https://isms.morgan-dev.site/teacher/gradebook
  * Node Name: `https://isms.morgan-dev.site/teacher/gradebook`
  * Method: `GET`
  * Parameter: ``
  * Attack: ``
  * Evidence: `s; Attendance comes from the server. The`
  * Other Info: `The following pattern was used: \bFROM\b and was detected in likely comment: "// possible; a teacher's own category the mean of its item %s; Attendance comes from the server. The", see evidence field for the suspicious comment/snippet.`
* URL: https://isms.morgan-dev.site/teacher/gradebook%3Fsection=1&subject=4
  * Node Name: `https://isms.morgan-dev.site/teacher/gradebook (section,subject)`
  * Method: `GET`
  * Parameter: ``
  * Attack: ``
  * Evidence: `s; Attendance comes from the server. The`
  * Other Info: `The following pattern was used: \bFROM\b and was detected in likely comment: "// possible; a teacher's own category the mean of its item %s; Attendance comes from the server. The", see evidence field for the suspicious comment/snippet.`


Instances: 2

### Solution

Remove all comments that return information that may help an attacker and fix any underlying problems they refer to.

### Reference



#### CWE Id: [ 615 ](https://cwe.mitre.org/data/definitions/615.html)


#### WASC Id: 13

#### Source ID: 3

### [ Re-examine Cache-control Directives ](https://www.zaproxy.org/docs/alerts/10015/)



##### Informational (Low)

### Description

The cache-control header has not been set properly or is missing, allowing the browser and proxies to cache content. For static assets like css, js, or image files this might be intended, however, the resources should be reviewed to ensure that no sensitive content will be cached.

* URL: https://isms.morgan-dev.site
  * Node Name: `https://isms.morgan-dev.site`
  * Method: `GET`
  * Parameter: `cache-control`
  * Attack: ``
  * Evidence: `no-cache, private`
  * Other Info: ``
* URL: https://isms.morgan-dev.site/robots.txt
  * Node Name: `https://isms.morgan-dev.site/robots.txt`
  * Method: `GET`
  * Parameter: `cache-control`
  * Attack: ``
  * Evidence: ``
  * Other Info: ``
* URL: https://isms.morgan-dev.site/teacher/attendance
  * Node Name: `https://isms.morgan-dev.site/teacher/attendance`
  * Method: `GET`
  * Parameter: `cache-control`
  * Attack: ``
  * Evidence: `no-cache, private`
  * Other Info: ``
* URL: https://isms.morgan-dev.site/teacher/dashboard
  * Node Name: `https://isms.morgan-dev.site/teacher/dashboard`
  * Method: `GET`
  * Parameter: `cache-control`
  * Attack: ``
  * Evidence: `no-cache, private`
  * Other Info: ``
* URL: https://isms.morgan-dev.site/teacher/gradebook
  * Node Name: `https://isms.morgan-dev.site/teacher/gradebook`
  * Method: `GET`
  * Parameter: `cache-control`
  * Attack: ``
  * Evidence: `no-cache, private`
  * Other Info: ``

Instances: Systemic


### Solution

For secure content, ensure the cache-control HTTP header is set with "no-cache, no-store, must-revalidate". If an asset should be cached consider setting the directives "public, max-age, immutable".

### Reference


* [ https://cheatsheetseries.owasp.org/cheatsheets/Session_Management_Cheat_Sheet.html#web-content-caching ](https://cheatsheetseries.owasp.org/cheatsheets/Session_Management_Cheat_Sheet.html#web-content-caching)
* [ https://developer.mozilla.org/en-US/docs/Web/HTTP/Reference/Headers/Cache-Control ](https://developer.mozilla.org/en-US/docs/Web/HTTP/Reference/Headers/Cache-Control)
* [ https://grayduck.mn/2021/09/13/cache-control-recommendations/ ](https://grayduck.mn/2021/09/13/cache-control-recommendations/)


#### CWE Id: [ 525 ](https://cwe.mitre.org/data/definitions/525.html)


#### WASC Id: 13

#### Source ID: 3

### [ Session Management Response Identified ](https://www.zaproxy.org/docs/alerts/10112/)



##### Informational (Medium)

### Description

The given response has been identified as containing a session management token. The 'Other Info' field contains a set of header tokens that can be used in the Header Based Session Management Method. If the request is in a context which has a Session Management Method set to "Auto-Detect" then this rule will change the session management to use the tokens identified.

* URL: https://isms.morgan-dev.site
  * Node Name: `https://isms.morgan-dev.site`
  * Method: `GET`
  * Parameter: `yasis-isms-session`
  * Attack: ``
  * Evidence: `yasis-isms-session`
  * Other Info: `cookie:yasis-isms-session
cookie:XSRF-TOKEN`
* URL: https://isms.morgan-dev.site/behavior
  * Node Name: `https://isms.morgan-dev.site/behavior`
  * Method: `GET`
  * Parameter: `yasis-isms-session`
  * Attack: ``
  * Evidence: `yasis-isms-session`
  * Other Info: `cookie:yasis-isms-session
cookie:XSRF-TOKEN`
* URL: https://isms.morgan-dev.site/lesson-plans
  * Node Name: `https://isms.morgan-dev.site/lesson-plans`
  * Method: `GET`
  * Parameter: `yasis-isms-session`
  * Attack: ``
  * Evidence: `yasis-isms-session`
  * Other Info: `cookie:yasis-isms-session
cookie:XSRF-TOKEN`
* URL: https://isms.morgan-dev.site/report-cards
  * Node Name: `https://isms.morgan-dev.site/report-cards`
  * Method: `GET`
  * Parameter: `yasis-isms-session`
  * Attack: ``
  * Evidence: `yasis-isms-session`
  * Other Info: `cookie:yasis-isms-session
cookie:XSRF-TOKEN`
* URL: https://isms.morgan-dev.site/teacher/announcements
  * Node Name: `https://isms.morgan-dev.site/teacher/announcements`
  * Method: `GET`
  * Parameter: `yasis-isms-session`
  * Attack: ``
  * Evidence: `yasis-isms-session`
  * Other Info: `cookie:yasis-isms-session
cookie:XSRF-TOKEN`
* URL: https://isms.morgan-dev.site/teacher/attendance
  * Node Name: `https://isms.morgan-dev.site/teacher/attendance`
  * Method: `GET`
  * Parameter: `yasis-isms-session`
  * Attack: ``
  * Evidence: `yasis-isms-session`
  * Other Info: `cookie:yasis-isms-session
cookie:XSRF-TOKEN`
* URL: https://isms.morgan-dev.site/teacher/classes
  * Node Name: `https://isms.morgan-dev.site/teacher/classes`
  * Method: `GET`
  * Parameter: `yasis-isms-session`
  * Attack: ``
  * Evidence: `yasis-isms-session`
  * Other Info: `cookie:yasis-isms-session
cookie:XSRF-TOKEN`
* URL: https://isms.morgan-dev.site/teacher/dashboard
  * Node Name: `https://isms.morgan-dev.site/teacher/dashboard`
  * Method: `GET`
  * Parameter: `yasis-isms-session`
  * Attack: ``
  * Evidence: `yasis-isms-session`
  * Other Info: `cookie:yasis-isms-session
cookie:XSRF-TOKEN`
* URL: https://isms.morgan-dev.site/teacher/gradebook
  * Node Name: `https://isms.morgan-dev.site/teacher/gradebook`
  * Method: `GET`
  * Parameter: `yasis-isms-session`
  * Attack: ``
  * Evidence: `yasis-isms-session`
  * Other Info: `cookie:yasis-isms-session
cookie:XSRF-TOKEN`
* URL: https://isms.morgan-dev.site/teacher/leave
  * Node Name: `https://isms.morgan-dev.site/teacher/leave`
  * Method: `GET`
  * Parameter: `yasis-isms-session`
  * Attack: ``
  * Evidence: `yasis-isms-session`
  * Other Info: `cookie:yasis-isms-session
cookie:XSRF-TOKEN`


Instances: 10

### Solution

This is an informational alert rather than a vulnerability and so there is nothing to fix.

### Reference


* [ https://www.zaproxy.org/docs/desktop/addons/authentication-helper/session-mgmt-id/ ](https://www.zaproxy.org/docs/desktop/addons/authentication-helper/session-mgmt-id/)



#### Source ID: 3

### [ User Controllable HTML Element Attribute (Potential XSS) ](https://www.zaproxy.org/docs/alerts/10031/)



##### Informational (Low)

### Description

This check looks at user-supplied input in query string parameters and POST data to identify where certain HTML attribute values might be controlled. This provides hot-spot detection for XSS (cross-site scripting) that will require further review by a security analyst to determine exploitability.

* URL: https://isms.morgan-dev.site/calendar%3Fmonth=12&year=2026
  * Node Name: `https://isms.morgan-dev.site/calendar (month,year)`
  * Method: `GET`
  * Parameter: `month`
  * Attack: ``
  * Evidence: ``
  * Other Info: `User-controlled HTML attribute values were found. Try injecting special characters to see if XSS might be possible. The page at the following URL:

https://isms.morgan-dev.site/calendar?month=12&year=2026

appears to include user input in:
a(n) [circle] tag [cx] attribute

The user input found was:
month=12

The user-controlled value was:
12`


Instances: 1

### Solution

Validate all input and sanitize output it before writing to any HTML attributes.

### Reference


* [ https://cheatsheetseries.owasp.org/cheatsheets/Input_Validation_Cheat_Sheet.html ](https://cheatsheetseries.owasp.org/cheatsheets/Input_Validation_Cheat_Sheet.html)


#### CWE Id: [ 20 ](https://cwe.mitre.org/data/definitions/20.html)


#### WASC Id: 20

#### Source ID: 3


