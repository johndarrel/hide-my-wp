# WP Ghost (Hide My WP Ghost): WordPress security plugin

WP Ghost is a free WordPress security plugin that lets you replace the public `wp-login.php` and `wp-admin` URLs with custom paths and block the original addresses. It also filters requests through the 2026 Ghost Firewall and adds brute force protection and two-factor authentication (2FA).

This repository mirrors the free plugin published on WordPress.org as [`hide-my-wp`](https://wordpress.org/plugins/hide-my-wp/). Each release on WordPress.org is committed here with the same files. For help, use the [WordPress.org support forum](https://wordpress.org/support/plugin/hide-my-wp/) or the [documentation](https://wpghost.com/kb/). Security reports go through the private channel described below.

| Field | Value |
|---|---|
| Plugin name on WordPress.org | Hide My WP Ghost - Security & Firewall |
| Slug | `hide-my-wp` |
| Current version | 7.0.23 |
| Requires WordPress | 5.8 or later |
| Tested up to | WordPress 7.1 |
| Requires PHP | 7.4 or later |
| Web servers | Nginx, Apache, LiteSpeed, IIS |
| License | GPLv2 or later |
| Download | [wordpress.org/plugins/hide-my-wp](https://wordpress.org/plugins/hide-my-wp/) |
| Documentation | [wpghost.com/kb](https://wpghost.com/kb/) |
| Websites | [wpghost.com](https://wpghost.com) and [hidemywpghost.com](https://hidemywpghost.com) |

## How WP Ghost prevents attacks

WP Ghost is a hack-prevention plugin. Most WordPress hacks start with a bot scan that looks for `/wp-login.php`, `/wp-admin` and known plugin folders, then aims an exploit at what it finds. WP Ghost works on three layers:

| Layer | What it does | Plan |
|---|---|---|
| Architecture (Paths Security) | Changes 30+ default paths and plugin and theme names, so a scan finds no WordPress target; the old paths can return a 404 | Free |
| Filtering (2026 Ghost Firewall) | Rejects exploit requests in URLs, forms, comments, `admin-ajax.php`, the REST API and file uploads before they reach your plugins or database | Free |
| Intelligence (IP block automation) | Bans an IP address that keeps triggering firewall rules or probing secured paths | Premium |

## Attacks and problems WP Ghost handles

| Attack or problem | How WP Ghost handles it | Plan |
|---|---|---|
| Bots fingerprint the site as WordPress from `/wp-admin`, `/wp-login.php` and `/wp-content/plugins/` | Paths Security changes those paths in the site's HTML and can block the defaults | Free |
| Scanners match plugin and theme folder names to known vulnerabilities before a patch is out | Plugin and theme names are changed in the source code, so the scan doesn't match the site | Free |
| Version numbers, generator tags and HTML comments reveal the WordPress setup | Footprint removal strips version tags, generator meta, RSD links and comments | Free |
| Brute force and credential stuffing on `wp-login.php` | A custom login URL, attempt limits, lockouts, and reCAPTCHA or a Math CAPTCHA | Free |
| Stolen or phished passwords | 2FA with passkeys (Face ID, Touch ID, Windows Hello), authenticator apps or email codes, required by user role if you choose | Free |
| SQL injection and cross-site scripting (XSS) | The 2026 Ghost Firewall checks URLs, query strings, form and comment fields, JSON and XML bodies | Free |
| PHP shells uploaded through a form or a vulnerable plugin | Upload checks block PHP files, double extensions such as `.php.jpg`, PHP code inside images and scripts in SVG files | Free |
| A sign-up request that tries to make itself administrator | Privilege escalation checks block requests that set an admin role or change core options | Free |
| XML-RPC brute force and pingback abuse | `xmlrpc.php` can be disabled | Free |
| User lists scraped through the REST API or `?author=1` | REST API access limited to logged-in users and user enumeration blocked | Free |
| Probes for `.env`, `.git`, `wp-config.php` or `readme.html` | Firewall checks from the 7G level up, and common files hidden | Free |
| Folder contents listed in the browser | Directory browsing turned off | Free |
| Clickjacking and injected scripts | Security headers: Content-Security-Policy, HSTS, X-Frame-Options, X-Content-Type-Options | Free |
| Theme detector sites and copy-paste of page content | Theme Detectors blocking, and right-click and copy shortcuts disabled | Free |
| WooCommerce card testing | Checkout and failed payment attempt limits for each IP address | Free |
| The same IP addresses attacking again and again | Manual IP, User-Agent and referrer blocking; automated IP blocking | Free / Premium |
| Attack traffic from countries the site doesn't serve | Country blocking (Geo-Security) for the whole site or specific paths | Premium |
| AI crawlers training on site content | AI Copyright Protection rules for `GPTBot`, `ClaudeBot`, `CCBot` and `Bytespider` | Premium |
| No record of what was blocked or who logged in | Security Threats Log and User Events Log; unlimited entries, 30-day cloud retention and email alerts in Premium | Free / Premium |
| Broken CSS or a lost login page after changing paths | Ghost Doctor tests and repairs paths; the Safe URL from the recovery file opens the dashboard | Free |
| A developer needs temporary admin access | Expiring Temporary Logins and one-time Magic Login links, capped at the creator's permission level | Free |
| Not knowing which setting to fix first | Security Check with a 0 to 100 score and prioritized tasks; AI Security Explanations in Premium | Free / Premium |

WP Ghost does not scan for malware already on disk. Keep WordPress and plugins updated, keep backups, and pair it with a malware scanner if a site needs cleanup after an infection.

## How to hide wp-login.php and change WordPress paths

Paths Security can change over 30 default WordPress paths, including `wp-admin`, `wp-login.php`, `wp-content`, `wp-includes`, `admin-ajax.php`, `/wp-json`, plugin directories and theme folders.

The files stay where they are. WP Ghost rewrites the public routes and can block requests to the old addresses. Changing a URL does not fix vulnerable plugin code or replace login authentication.

## Free WordPress firewall: the 2026 Ghost Firewall

Version 7.0.15 made the 2026 Ghost Firewall the default filter on new installs. Version 7.0.21 added checks inside the request: form fields, JSON and XML bodies, file uploads and cookies. The setting is under WP Ghost > Firewall & Headers > Firewall Strength.

| Level | What it checks |
|---|---|
| Minimal | Query strings |
| Medium | 6G rules for query strings and user agents |
| 7G Firewall | 7G rules for query strings, URLs and user agents |
| 8G Firewall | 8G rules for query strings, URLs, user agents and referrers |
| 2026 Ghost Firewall (recommended) | The 8G rules plus the request checks below |

From the 7G level up, WP Ghost also blocks probes for exposed files such as `.env`, `.git` and `composer.json`, and checks visitor comment and form submissions.

What the 2026 Ghost Firewall checks:

- SQL injection, cross-site scripting (XSS), directory traversal and scanner probes in URLs, query strings, user agents and referrers
- Every query and form field, plus JSON and XML request bodies, also on `admin-ajax.php`, `admin-post.php` and the `/wp-json` REST API, for visitors who are not logged in
- Risky file uploads: `.php`, `.phtml` and `.phar` files, double extensions such as `.php.jpg`, `.htaccess` and `.user.ini` files, PHP code hidden inside images, and scripts inside SVG and HTML uploads
- Privilege escalation: requests that try to set an admin role, admin capabilities, the registration options, or core options such as the site address, admin email and active plugins
- PHP object injection in fields, request bodies and cookies, plain or base64 encoded
- Server-Side Request Forgery (SSRF): cloud metadata addresses and non-web URL schemes
- File inclusion and secret files: PHP stream wrappers, PHP code sent as a data URL, and paths to `wp-config.php`, `/etc/passwd`, `.env` or SSH keys
- XML external entities (XXE) and shell commands that print a secret file
- Plugin exploit inputs: a PHP function name sent as a field value, a remote zip in a plugin or theme field, an author filter that is not a user ID, and REST batch calls nested in a batch
- Query string tricks: prototype pollution, NoSQL operators, SQL `ORDER BY` and `HAVING` probes, and backticks
- Exploit and scanner tools by user agent, and tags or SQL in the referrer

If a rule blocks a real form, add its rule code from the Security Threats Log to Whitelist Rules. Whitelisting a whole IP address or path also lets through every other request it covers. Full details are in the [2026 Ghost Firewall guide](https://wpghost.com/kb/2026-ghost-firewall/).

## Ghost Doctor

Ghost Doctor runs from WP Ghost > Level of Security and loads the site the way a logged-out visitor does. It checks the homepage HTML, theme CSS and JS files, `admin-ajax.php`, the REST API and the custom admin path.

| Step | What Ghost Doctor does |
|---|---|
| Detect | Reads the server type (Nginx, Apache, LiteSpeed or IIS), checks whether rewrite rules reached the server config file, and detects active cache plugins |
| Repair | Applies repairs from least invasive to fallback, such as serving CSS and JS through WordPress while a cache clears |
| Test | Tests each repair right after applying it and reverts it if the check still fails |
| Undo | Saves a configuration snapshot first, so Undo All Changes restores the previous setup |
| Server steps | Links to the hosting panel guide when a step needs a server reload outside WordPress |

Read the [Ghost Doctor guide](https://wpghost.com/kb/ghost-doctor/) and the [troubleshooting steps](https://wpghost.com/kb/wp-ghost-paths-not-working-ghost-doctor/).

## Brute force login protection

- Login attempt limits, lockout durations and IP whitelists, with custom thresholds
- Google reCAPTCHA v2, v3 and Enterprise, or a one-time Math CAPTCHA, with a built-in key tester
- Protection on standard logins, Elementor and page-builder login widgets, and WooCommerce login screens
- WooCommerce checkout and failed payment limits for each IP address

## Two-factor authentication (2FA)

- Passkey 2FA with Face ID, Touch ID, Windows Hello or hardware keys
- Authenticator app codes, email codes and backup codes
- Browser trust, and forced 2FA setup by user role

## Other features in the free plugin

| Area | Features |
|---|---|
| Paths | Custom lost password, registration and logout paths; renamed `wp-content`, `wp-includes` and uploads paths in public HTML; custom `admin-ajax.php` and `/wp-json` routes; 3 free security presets |
| Login page | Role-based login and logout redirects; Login Page Designer with 12 layouts and 10 color schemes |
| Headers and blocking | HTTP security headers (CSP, HSTS, X-Frame-Options, X-Content-Type-Options); IP, User-Agent and referrer blocking; Theme Detectors blocking |
| Logs and score | Security Threats Log with password and payment fields masked; User Events Log; GEO Threats Map of the top 5 countries; Security Optimization Score from 0 to 100 |
| Access | Temporary Logins and one-time Magic Login links capped at the creator's permission level; `xmlrpc.php` disabling; `/wp-json` limited to logged-in users; directory browsing turned off |
| Footprint removal | WordPress version numbers and generator tags removed; source map references and HTML comments stripped; `?author=1` queries and unauthenticated REST API user enumeration blocked |
| Tools | Ghost Doctor; Security Check task list; Text & URL Mapping; one-click login from Softaculous and aaPanel WP Toolkit |

## Free and Premium

| Feature | Free | Premium |
|---|---|---|
| Paths Security and the 3 free presets (Minimal, Lite Mode + Firewall, Lite Mode + Firewall + Brute Force + Logs + 2FA) | Yes | Yes |
| 2026 Ghost Firewall and the other 4 levels | Yes | Yes |
| Brute Force protection, CAPTCHA and checkout limits | Yes | Yes |
| 2FA, Passkeys, Temporary Logins and Magic Login | Yes | Yes |
| Security Check with a 0 to 100 score | Yes | Yes |
| Ghost Mode preset (all path changes, hidden file extensions, full footprint removal) | No | Yes |
| AI Security Explanations (monthly allowance) | No | Yes |
| Automated IP blocking after repeated firewall or Brute Force blocks | No | Yes |
| AI Copyright Protection (crawler rules for `GPTBot`, `ClaudeBot`, `PerplexityBot`, `CCBot`, `Bytespider`) | No | Yes |
| Unlimited log entries with filters, search and CSV export | No | Yes |
| 30-day cloud event retention | No | Yes |
| Email alert when Brute Force blocks an IP (Events Log on, at most one every 6 hours) | No | Yes |
| Country blocking (Geo-Security) for the site or specific paths | No | Yes |
| File extension hiding for `.php`, `.css`, `.js` and `.json` URLs | No | Yes |
| One-click database prefix rename, file permission repair and SALT key regeneration | No | Yes |

PerplexityBot supports AI search discovery, not foundation model training. Blocking it can limit how your site appears in that service. See all [WP Ghost Premium features](https://wpghost.com/features/).

## Security Check and AI Security Explanations

Security Check runs locally and gives a free score from 0 to 100 with prioritized tasks. AI Security Explanations, a Premium feature, turns those findings into one instruction per finding for your configuration.

Only the Security Check findings and six setup fields are sent: server type, config writability, rewrite presence, cache plugin presence, security mode and mapped file count. Page content, user records, passwords and database rows are not part of that request.

## Install

From the WordPress dashboard:

1. Open Plugins > Add New and search for "WP Ghost" or "Hide My WP Ghost".
2. Click Install Now, then Activate.
3. Open the WP Ghost menu in the left sidebar. Paths stay at the WordPress defaults until you pick a preset.
4. Save the recovery file with your Safe URL before changing login paths.
5. Pick a preset on the Level of Security screen. When you switch to Lite Mode, you can add your email and click Back up & Continue to activate the free account and back up your custom login path.
6. Run Frontend Check or Ghost Doctor to confirm your paths load.

With WP-CLI:

```bash
wp plugin install hide-my-wp --activate
```

Manual install: download the plugin zip from [WordPress.org](https://wordpress.org/plugins/hide-my-wp/), then use Plugins > Add New > Upload Plugin and activate it.

The plugin page also has a [video introduction](https://youtu.be/QMdoSN8dk1c), and [demo.wpghost.com](https://demo.wpghost.com/) is a live WP Ghost demo site.

## Compatibility

| Type | Compatible with |
|---|---|
| Web servers | Nginx, Apache, LiteSpeed, IIS |
| Hosting | WP Engine, Kinsta, Flywheel, SiteGround, InMotion Hosting, HostGator, GoDaddy, DreamHost, FastComet, Bitnami Apache, Bitnami Nginx, Google Cloud, AWS Lightsail, LiteSpeed Hosting, Ploi.io, CloudPanel, RunCloud, Softaculous, aaPanel, Rocket.net, YunoHost |
| Builders and themes | Elementor, Divi, Bricks Builder, Blocksy, Avada, Nicepage, Riode, Gutenberg Block Editor |
| Shops, languages, forms | WooCommerce, WPML, Polylang, Weglot, Contact Form 7, Gravity Forms, bbPress |
| Cache and performance | WP Rocket, LiteSpeed Cache (QUIC.cloud), W3 Total Cache, WP Super Cache, WP Fastest Cache, SiteGround Optimizer, NitroPack, Autoptimize, Hummingbird, Cachify, Cache Enabler, CDN Enabler, Asset CleanUp, Debloat |
| Other security plugins | Wordfence Security, Sucuri Security, Solid Security, Defender Security, WP Cerber, Shield Security, BBQ Firewall, Really Simple SSL, Limit Login Attempts Reloaded, Loginizer |
| SEO and management | Yoast SEO, Rank Math, All in One SEO, Squirrly SEO, Jetpack, MainWP, ManageWP, FluentSMTP, WP Social |

The full list is in the [compatibility guide](https://wpghost.com/kb/wp-ghost-compatibility-plugins-list/).

## Frequently asked questions

### What does WP Ghost do for WordPress security?
WP Ghost can change and hide default WordPress paths such as `wp-login.php`, filters requests with a firewall, limits brute force logins, adds 2FA and lists hardening tasks in Security Check.

### Is WP Ghost free?
Yes. The free WP Ghost plugin on WordPress.org includes Paths Security, the 2026 Ghost Firewall, Brute Force protection, 2FA and Security Check; Premium adds features such as automated IP blocking and cloud event retention.

### Does the free version include a WordPress firewall?
Yes. The free WP Ghost plugin has all 5 firewall levels, including the 2026 Ghost Firewall, which checks for SQL injection, XSS, PHP uploads, privilege escalation, PHP object injection and SSRF.

### How does WP Ghost protect against brute force login attacks?
WP Ghost limits failed login attempts per IP address with lockout durations and IP whitelists, adds reCAPTCHA or a Math CAPTCHA, and covers standard, page-builder and WooCommerce login forms. It also limits WooCommerce checkout and failed payment attempts per IP.

### What 2FA methods does WP Ghost support?
The free WP Ghost plugin supports passkeys (Face ID, Touch ID, Windows Hello, hardware keys), authenticator apps, email codes and backup codes, with forced 2FA setup by user role.

### How do I hide wp-login.php in WordPress?
In WP Ghost, open Change Paths, set a custom login path and turn on Hide "wp-login.php"; the default address then returns the response set under WP Ghost > Tweaks, such as a 404 page, a 403 error or the front page.

### Can I change wp-login.php without moving WordPress files?
Yes. WP Ghost rewrites the public URLs, can block the default address, and leaves WordPress files in their existing directories.

### Is hiding the WordPress login page enough to secure a site?
No. A custom login URL reduces exposure at the default address, but WordPress still needs updates, strong authentication and backups.

### Does WP Ghost remove malware?
No. It focuses on prevention and configuration checks; an existing infection needs a malware scanner and a cleanup process.

### Can WP Ghost run alongside Wordfence, Sucuri or Solid Security?
Yes. Review overlapping login, firewall and URL settings, then test your site's forms.

### Can WP Ghost stop WooCommerce card testing?
WP Ghost limits repeated checkout submissions and failed payment attempts from the same IP address; distributed attacks may need controls from your payment provider or host.

### Will changing WordPress paths affect SEO?
Path changes target system URLs, not post permalinks, but blocked assets or crawler rules can affect search access, so run Frontend Check and verify public pages after changes.

### Does WP Ghost support Multisite and Nginx?
Yes. It supports Multisite and generates Nginx rewrite rules, which your host may need to apply.

### I forgot my custom login URL. How do I get back in?
Use the Safe URL from your recovery file, or rename `/wp-content/plugins/hide-my-wp` over FTP or SFTP to deactivate WP Ghost and restore the default login route.

### How do I change paths inside wp-admin too?
Add `define('HMW_ALWAYS_CHANGE_PATHS', true);` to `wp-config.php` after backing it up, then save your WP Ghost settings.

## Reporting a security vulnerability

Report security issues privately through the [Patchstack disclosure program](https://patchstack.com/database/report) or by email to `security@hidemywpghost.com`. Reports are acknowledged within 48 hours, and disclosure is coordinated within 90 days. Please don't post vulnerability details in public issues or the support forum before a fix ships.

Each version gets security updates for 5 years from its release date. The full policy is in [`SECURITY.md`](SECURITY.md), and bundled third-party components are listed in [`sbom.json`](sbom.json).

## Changelog and translations

The full changelog is in [`readme.txt`](readme.txt) and on the [WordPress.org plugin page](https://wordpress.org/plugins/hide-my-wp/#developers). Translations are managed on [translate.wordpress.org](https://translate.wordpress.org/projects/wp-plugins/hide-my-wp/).

## License

GPLv2 or later. See [gnu.org/licenses/gpl-2.0.html](https://www.gnu.org/licenses/gpl-2.0.html).
