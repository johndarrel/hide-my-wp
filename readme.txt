=== Hide My WP Ghost - Security & Firewall, Hide Login, 2FA ===
Contributors: johndarrel
Tags: security,firewall,brute force,login,hide my wp
Requires at least: 5.8
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 7.2.01
License: GPLv2 or later
License URI: http://www.gnu.org/licenses/gpl-2.0.html

Hide My WP Ghost is a WordPress security plugin that hides WP paths and protects your site with Path Security, Firewall, Brute Force Protection, 2FA

== Description ==

**WP Ghost (formerly Hide My WP Ghost)** is a **WordPress security plugin focused on hack prevention** that changes and secures default paths, **filters requests through the Firewall**, and **helps block automated scanners probing default WordPress URLs**.

Paths Security changes public URLs such as `wp-login.php` and restricts access to their default addresses. WP Ghost also includes two-factor authentication (2FA) and a Security Check with tasks for your site's settings.

= WordPress security problems WP Ghost can help with =

* **Repeated failed logins**: set attempt limits and lockout durations under Brute Force protection.
* Bots requesting `wp-login.php`: use a custom login URL and block the default address.
* **Visible plugin folders**: change the public paths used in your site's HTML.
* **Suspicious requests**: use the 2026 Ghost Firewall to filter supported attack patterns.
* **Unclear security settings**: run Security Check and review its prioritized tasks.
* **Repeated WooCommerce payment attempts**: set checkout attempt limits for each IP address.

WP Ghost focuses on attack prevention and WordPress hardening. Keep WordPress and its plugins updated, keep backups, and check your files with the free <a href="https://wpghost.com/kb/malware-integrity-scan/">WP Ghost Malware Scan</a>.

[youtube https://youtu.be/QMdoSN8dk1c]

**Official websites:** <a href="https://wpghost.com">WP Ghost</a> and <a href="https://hidemywpghost.com">Hide My WP Ghost</a>.

= WP Ghost Malware Scan (free, separate plugin) =

WP Ghost Malware Scan adds a **Malware Scan** page to the WP Ghost menu. It works with the free and the premium plugin.

* Compares WordPress, plugins and themes from WordPress.org with the **official files**
* Searches your other files and the **database** for malware, hidden administrators and injected scripts
* **Repair, clean or quarantine** a file when you press the button; the scan itself only reads
* Runs in the background on the days you choose and emails you when it finds something new

Open **WP Ghost > Overview**, choose **Malware & Integrity Scan** and click **Install Free**. WP Ghost then downloads the plugin from account.wpghost.com and activates it. You can also get the zip from the <a href="https://wpghost.com/kb/malware-integrity-scan/">Malware Scan page</a> and upload it yourself. Keep your backups too: no scan finds every malicious file.

= How Paths Security changes public URLs =

WP Ghost **changes and secures over 30 default WordPress paths**, including `wp-admin`, `wp-login.php`, `wp-content`, `wp-includes`, `admin-ajax.php`, `/wp-json`, plugin directories, and theme folders.

Paths Security rewrites public routes and can block requests to their old addresses. Changing a URL does not fix vulnerable plugin code or replace login authentication.

= 2026 Ghost Firewall =

The 2026 Ghost Firewall is WP Ghost's own set of rules, built for the threats WordPress websites face in 2026, for maximum website protection. It checks addresses, form fields, JSON and XML bodies, file uploads and cookies, and it is the default on new installs. Choose it under **WP Ghost > Firewall & Headers > Firewall Strength**.

WP Ghost uses server rules and application checks, depending on the request and configuration. Test forms and checkout after changing firewall settings.

= Firewall levels =

* **2026 Ghost Firewall** (recommended): WP Ghost's own rules for maximum protection, with all the checks listed below
* **Lighter levels:** Minimal, Medium, 7G and 8G, for websites that need fewer checks

The 2026 Ghost Firewall also blocks probes for exposed files such as `.env`, `.git` and `composer.json`, and checks visitor comment and form submissions.

= What the 2026 Ghost Firewall checks =

* **SQL injection, cross-site scripting (XSS), directory traversal and scanner probes** in URLs, query strings, user agents and referrers
* **Every query and form field, plus JSON and XML request bodies**, also on `admin-ajax.php`, `admin-post.php` and the `/wp-json` REST API, for visitors who are not logged in
* **File uploads with PHP code:** `.php`, `.phtml` and `.phar` files, double extensions such as `.php.jpg`, `.htaccess` and `.user.ini` files, PHP code hidden inside images, and scripts inside SVG and HTML uploads
* **Privilege escalation:** requests that try to set an admin role, admin capabilities, the registration options, or core options such as the site address, admin email and active plugins
* **SQL, server commands, PHP and scripts** sent in a form field, a cookie, the user agent or the referrer. A message that only mentions such words still arrives
* **PHP object injection** in fields, request bodies and cookies, plain or base64 encoded
* **Server-Side Request Forgery (SSRF):** cloud metadata addresses, addresses inside your server and non-web URL schemes
* **File inclusion and secret files:** PHP stream wrappers, PHP code sent as a data URL, and paths to `wp-config.php`, `/etc/passwd`, `.env` or SSH keys
* **XML external entities (XXE)** and shell commands that print a secret file
* **Plugin exploit inputs:** a PHP function name sent as a field value, a remote zip in a plugin or theme field, an author filter that is not a user ID, and REST batch calls nested in a batch
* **Query string tricks:** prototype pollution, NoSQL operators, SQL `ORDER BY` and `HAVING` probes, and backticks
* **Exploit and scanner tools** by user agent, and tags or SQL in the referrer

Every 2026 check runs in linear time, so very long requests stay fast. A request that blocks a real form can pass: add its rule code from the **Security Threats Log** to **Whitelist Rules**, or whitelist the IP address or path.

Read the <a href="https://wpghost.com/kb/2026-ghost-firewall/">2026 Ghost Firewall documentation</a>.

= Ghost Doctor path checks and repairs =

Nginx needs rewrite rules outside `.htaccess`. Apache and managed hosts can also restrict rewrite settings. Cached CSS URLs can leave a page unstyled after path changes.

**Ghost Doctor** runs from **WP Ghost > Level of Security** and tests the site the way a logged-out visitor loads it. It checks the homepage HTML, theme CSS and JS files, `admin-ajax.php`, the REST API, and the custom admin path.

= How Ghost Doctor repairs a broken path =

* **Reads your server type** (Nginx, Apache, LiteSpeed, IIS, Caddy, or Lighttpd), checks whether rewrite rules are written to the server config file, and detects active cache plugins
* **Applies repairs from least invasive to fallback**, such as serving CSS and JS through WordPress while a cache clears or switching to a mode that needs no server rewrites
* **Tests each repair right after applying it and reverts the change if the check still fails**
* **Saves a configuration snapshot before changing anything**, so clicking **Undo All Changes** restores your previous setup
* **Links to the exact hosting panel guide** when a step requires a server reload outside WordPress

Read the <a href="https://wpghost.com/kb/ghost-doctor/">Ghost Doctor guide</a> and the <a href="https://wpghost.com/kb/wp-ghost-paths-not-working-ghost-doctor/">troubleshooting steps</a>.

= AI Security Explanations =

Security Check runs locally and provides a free score from 0 to 100, with prioritized tasks.

Clicking **AI Security Explanations** sends those findings and setup details to generate a report for your configuration.

**AI Security Explanations come with WP Ghost Premium** and use a **monthly allowance of checks**.

= What the report returns =

* **One summary paragraph** at the top answering whether your current configuration is exposed
* **Plain headlines** that replace internal task names with the actual risk on your server
* **One instruction per finding** telling you which setting or file to change
* **An on-demand Details panel** explaining what an attacker can do with that finding on your server type
* **A re-ordered task list** ranked by what exposes your site right now

Only the findings on your Security Check screen and six setup parameters (server type, config writability, rewrite presence, cache plugin presence, security mode, and mapped file count) are sent. This AI request excludes page content, user records, passwords and database rows. Premium cloud event retention is a separate feature.

= Requests and activity covered by WP Ghost controls =

* **Brute force login and credential stuffing** on `wp-login.php`, custom login forms, WooCommerce accounts, and REST API Application Passwords
* **SQL injection (SQLi) and cross-site scripting (XSS)** in URLs, query strings, and form submissions
* Plugin and theme probes that rely on default `/wp-content/plugins/` folder names
* **XML-RPC pingback amplification** and unauthenticated `/wp-json` user scraping
* **Automated bot reconnaissance** looking for WordPress version tags, generator meta tags, and source map comments
* **WooCommerce checkout card testing** from repeated IP requests

= Features in the free plugin =

= 1. Change and secure paths (Paths Security) =

* Change `wp-admin` and `wp-login.php` to custom names and return a 404 or custom redirect on the default URLs
* Change the **lost password, registration, and logout paths**
* Rename `wp-content`, `wp-includes`, and the uploads path in public HTML
* Change `admin-ajax.php` and the `/wp-json` REST API route
* **Activate** protection in one click with **3 security presets**: Minimal, Lite Mode + Firewall, or Lite Mode + Firewall + Brute Force + Logs + 2FA
* Verify your homepage, theme assets, and API routes with **Frontend Check and Ghost Doctor** before saving path changes
* Set **role-based login and logout redirect URLs**
* Style your custom login URL with the **Login Page Designer** using a custom logo, background, and 10 color schemes

= 2. Firewall and login security =

* Filter requests with the **2026 Ghost Firewall**, or choose a lighter firewall level
* Block **Theme Detectors** crawlers that look up your theme and plugins
* Whitelist trusted **IP addresses, paths and firewall rule codes**
* Log in without passwords using **Passkey 2FA** (Face ID, Touch ID, Windows Hello, or hardware keys)
* Enable Authenticator app codes, email 2FA codes with a test email, backup codes, browser trust, and **forced 2FA setup by user role**
* Send **HTTP security headers:** Content-Security-Policy (CSP), HSTS, X-Frame-Options, and X-Content-Type-Options
* Block specific **IP addresses, User-Agents, and referrers**
* View blocked requests in the **Security Threats Log** with password and payment fields masked
* Track logins, role updates, and admin actions in the **User Events Log**
* Check the top 5 attack origin countries on the **Overview GEO Threats Map**
* Track your **0 to 100 Security Optimization Score** on the Overview and Security Check screens, and on the WordPress dashboard for the roles you choose
* Get an **email alert** when the WP Ghost rules in the server config file are changed or removed
* Create expiring **Temporary Logins** and one-time **Magic Login** email links capped at the creator's permission level

= 3. Footprint removal =

* Strip **WordPress version numbers and meta generator tags** from the HTML head
* Remove **source map references** inside inline scripts and styles and strip HTML comments
* Block `?author=1` queries and **unauthenticated REST API user enumeration**
* Hide the **top admin toolbar** on the frontend for selected roles
* Disable `wp-emoji` scripts, RSD links, and `wp-admin` prefetch hints

= 4. Access and endpoint controls =

* Disable `xmlrpc.php` requests when your site does not need XML-RPC integrations
* Restrict `/wp-json` REST API access to logged-in users; test integrations that use public endpoints
* Disable right-click and selected copy shortcuts on public pages; these controls do not prevent downloading page content
* Turn off **directory browsing** across WordPress folders

= 5. Brute force and checkout protection =

* Add **Cloudflare Turnstile**, **Google reCAPTCHA v2, v3, Enterprise**, or **one-time tokenized Math CAPTCHA** to login, lost password and signup forms, with a built-in key tester
* Refuse **leaked passwords** and require **strong passwords** when staff set a new one (both off by default). The leak check sends only the first 5 characters of the password's SHA-1 hash to [Have I Been Pwned](https://haveibeenpwned.com/Passwords) ([privacy policy](https://haveibeenpwned.com/Privacy))
* Protect standard logins, Elementor and page-builder login widgets, and WooCommerce login screens
* Limit repeated **WooCommerce checkout submissions and failed payment attempts** from the same IP address
* Set **custom attempt thresholds, lockout durations, and IP whitelists**

= 6. Diagnostics and extra tools =

* Repair broken path or cache setups with **Ghost Doctor** and revert any test using saved snapshots
* Work through a single **prioritized Security Check task list** grouped into action bands like "worth fixing this week"
* Rewrite specific CSS class names, IDs, or URLs in page output with **Text & URL Mapping**
* Log in with one click from **Softaculous** (cPanel, Plesk, DirectAdmin, Webuzo, CentOS Web Panel) and **aaPanel WP Toolkit**
* Set up, copy and recover settings from the command line with **WP-CLI**: `wp hmwp status`, `wp hmwp mode lite`, `wp hmwp import`, `wp hmwp recover`
* Let an AI assistant read your WP Ghost status, settings, Security Check and threat statistics through an MCP plugin. Read only, off by default, and it never sees keys, tokens or the Safe URL

= WP Ghost Premium features =

* **Ghost Mode preset:** turns on all path changes, hides file extensions, and enables full footprint removal in one click
* Monthly allowance of **AI Security Explanations** included with your subscription
* **Automated IP blocking** when an address triggers repeated firewall or brute-force blocks
* **AI Copyright Protection:** crawler controls at the firewall and in `robots.txt`, including rules for `GPTBot`, `ClaudeBot`, `PerplexityBot`, `CCBot` and `Bytespider`
* **Unlimited Security Threats Log and User Events Log entries** with country, status, and threat filters, search, and CSV export
* **30-day cloud event retention** for audit history
* **Email alerts when Brute Force blocks an IP** (with the Events Log on; at most one alert every 6 hours)
* **Country blocking (Geo-Security)** for the whole site or specific paths
* **File extension hiding** for `.php`, `.css`, `.js`, and `.json` URLs
* **One-click database prefix rename, file permission repair, and SALT key regeneration**

PerplexityBot supports AI search discovery, not foundation model training. Review crawler rules before enabling **AI Copyright Protection**; blocking a search crawler can limit visibility in that service.

See all <a href="https://wpghost.com/features/">WP Ghost Premium features</a>.

= Compare free WordPress security plugins =

Read <a href="https://dev.to/cifi/10-best-free-wordpress-security-plugins-for-2027-2ka3">10 best free WordPress security plugins for 2027</a>, an article by an official WP Ghost partner who tested them in December 2026.

== Technical compatibility ==

* **Hosting environments:** WP Engine, Kinsta, Flywheel, SiteGround, InMotion Hosting, HostGator, GoDaddy, DreamHost, FastComet, Bitnami Apache, Bitnami Nginx, Google Cloud, AWS Lightsail, LiteSpeed Hosting, Ploi.io, CloudPanel, RunCloud, **Softaculous**, aaPanel, Rocket.net, and YunoHost.
* **Web servers:** Nginx, Apache, LiteSpeed, IIS, Caddy, and Lighttpd.
* **Plugins and builders:** WooCommerce, Elementor, Divi, Bricks Builder, Blocksy, Avada, Nicepage, Riode, Gutenberg Block Editor, WPML, Polylang, Weglot, WP Rocket, LiteSpeed Cache (QUIC.cloud), W3 Total Cache, WP Super Cache, WP Fastest Cache, SiteGround Optimizer, NitroPack, Autoptimize, Hummingbird, Cachify, Cache Enabler, CDN Enabler, Asset CleanUp, Debloat, Wordfence Security, Sucuri Security, Solid Security, Defender Security, WP Cerber, Shield Security, BBQ Firewall, Really Simple SSL, Yoast SEO, Rank Math, All in One SEO, Squirrly SEO, Contact Form 7, Gravity Forms, Jetpack, bbPress, MainWP, ManageWP, FluentSMTP, Limit Login Attempts Reloaded, Loginizer, and WP Social.

== Installation ==

= From your WordPress dashboard =

1. Open **Plugins > Add New** in your WordPress admin area.
2. Search for **"WP Ghost"**.
3. Click **Install Now**, then click **Activate**.
4. Open the **WP Ghost menu** in the left sidebar. Paths stay at the WordPress defaults until you pick a preset.
5. Save the recovery file containing your **Safe URL** before changing login paths.
6. Select a preset on the **Level of Security** screen. After you save Lite Mode, click **Activate Now** and connect your free account with Google, GitHub or your email. Your custom login path is then backed up in your account.
7. Run Frontend Check or **Ghost Doctor** to confirm your paths load.

= Manual installation =

1. Download `hide-my-wp.zip` from WordPress.org or your WP Ghost account.
2. Log in to `/wp-admin` as an Administrator.
3. Open **Plugins > Add New > Upload Plugin**.
4. Choose `hide-my-wp.zip` and click **Install Now**.
5. Click **Activate Plugin**, then open the **WP Ghost menu**.

= Reporting a security vulnerability =

**Report security issues in WP Ghost privately** through our Patchstack disclosure program at `patchstack.com/database/report` or email `security@hidemywpghost.com`. We acknowledge reports within 48 hours and coordinate disclosure within 90 days. **Please do not post vulnerability details in the public support forum before a fix ships.**

The full policy is in the plugin's `SECURITY.md` file, and bundled third-party components are listed in `sbom.json`.

**Support period:** We provide **security updates for 5 years** from each version's release date. Version 7.2.01, released December 2026, is supported until December 2031.

= Documentation and guides =

* <a href="https://wpghost.com/kb/">WP Ghost Knowledge Base</a>
* <a href="https://wpghost.com/kb/2026-ghost-firewall/">2026 Ghost Firewall guide</a>
* <a href="https://wpghost.com/kb/ghost-doctor/">Ghost Doctor self-check and repair guide</a>
* <a href="https://wpghost.com/kb/wp-ghost-paths-not-working-ghost-doctor/">Troubleshooting paths with Ghost Doctor</a>

== Screenshots ==

1. WP Ghost Overview: Your security score, the threats of the last 7 days and the countries they came from.
2. **Level of Security**: Turn on protection with one click and let **Ghost Doctor** check your paths.
3. **WP Ghost Malware Scan** (free, separate plugin): Find infected files and clean them with one button.
4. **WP Ghost Malware Scan** (free, separate plugin): See the bad line marked in the file before you clean it.
5. **2026 Ghost Firewall**: Request filtering settings.
6. **Security Threats Log**: Recent threats blocked by WP Ghost.
7. Modern Authentication: Secure logins with 2FA and Passkey (Passwordless) support.
8. Brute Force Defense: Integrated Cloudflare Turnstile, Google reCAPTCHA and Math protection for authentication paths.
9. **Security Check**: Your score from 0 to 100 and what to do next.
10. Paths Security: Customize and secure your login and registration entry points.
11. Admin Security: Change and secure the wp-admin path and manage access to the default URL.
12. Core Security: Harden your system paths (wp-content, uploads, includes) against bot reconnaissance.
13. API Security: Secure the REST API and XML-RPC and set access restrictions.
14. Header Security: Add HTTP security headers and remove the ones that show your server details.
15. **Login Page Design**: Your own logo, background and colors on the login page.
16. Safe Access: Manage **Temporary Logins** and Magic Links for developer access.
17. Hardening Tweaks: Remove WordPress version tags and metadata.
18. Redirect Logic: Custom 404 and role-based redirect options for secured paths.
19. Text Mapping: Change class names and IDs in your source code in page output.
20. URL Mapping: Rewrite internal URLs and asset paths.
21. Front-end View: Example of a custom login path (`/newlogin`).
22. Attack Blocked: Default `wp-login.php` returns a 404 error to bots.
23. Access Denied: Default `wp-admin` path is hidden from public requests.
24. Page source: Core WordPress paths rewritten in HTML output.

== Frequently Asked Questions ==

= What does WP Ghost do for WordPress security? =
WP Ghost provides request filtering, login protection and path controls, with Security Check tasks for WordPress hardening.

= What is new in WP Ghost in December 2026? =
* **2026 Ghost Firewall:** SQL, server commands and scripts are also checked in form fields, cookies, the user agent and the referrer
* Staff can't pick a password from the public leak lists, or a weak one, when you turn on **Refuse Leaked Passwords** and **Require Strong Passwords**
* People who sign in with a **passkey** get backup codes
* **2FA by email:** send yourself a test email first
* You get an **email** if another plugin or a person changes the WP Ghost rules in the server config file
* Editors or other roles you pick can see the **security score** on their dashboard
* **Cloudflare Turnstile** joined reCAPTCHA and Math in Brute Force protection
* `wp hmwp` sets up and recovers WP Ghost from the **command line**
* AI assistants can read the WP Ghost status, if you allow it
* **Disable Random Post URL** turns off the `/random` and `?random` addresses of WordPress 7.2

= Is WP Ghost a free WordPress security plugin? =
The free plugin includes the 2026 Ghost Firewall, Brute Force protection, 2FA and Security Check; Premium adds features such as automated IP blocking and cloud event retention.

= Can I reduce repeated WordPress login attempts? =
WP Ghost lets you set login attempt limits and lockouts, add CAPTCHA, and require 2FA for selected user roles.

= Can I change wp-login.php without moving WordPress files? =
WP Ghost rewrites public URLs while leaving WordPress files in their existing directories.

= Is hiding the WordPress login page enough to secure my site? =
A custom login URL reduces exposure at the default address, but WordPress still needs updates, strong authentication and backups.

= Does WP Ghost remove malware from an infected site? =
WP Ghost itself focuses on prevention. The free, separate <a href="https://wpghost.com/kb/malware-integrity-scan/">WP Ghost Malware Scan</a> plugin looks for infected files and can repair, clean or quarantine them. After an infection, also change the passwords, update everything and look for the way in.

= Do I still need WordPress security controls if my host has a firewall? =
Check which protections your host provides, then use WP Ghost for missing controls such as custom login paths or role-based 2FA.

= Can WP Ghost help with WooCommerce card testing? =
WP Ghost can limit repeated checkout submissions and failed payment attempts from the same IP address; distributed attacks may need controls from your payment provider or host.

= What does the free 2026 Ghost Firewall check? =
It checks URLs, query strings, user agents, referrers, form fields, JSON and XML bodies, uploads and cookies for injection, file inclusion, privilege escalation, PHP object injection and SSRF patterns. Comment and form checks run from the 7G level up.

= How does Ghost Doctor fix broken paths? =
**Ghost Doctor** tests the homepage and asset URLs as a logged-out visitor, applies supported repairs, and reverts changes that fail its follow-up check.

= Will Ghost Doctor change my settings automatically? =
**Ghost Doctor** starts when you click **Start Diagnosis** under **WP Ghost > Level of Security** and saves a snapshot for **Undo All Changes**.

= What are AI Security Explanations? =
**AI Security Explanations** turn Security Check findings into instructions for your configuration. They come with **WP Ghost Premium** and a monthly check allowance.

= What data does AI Security Explanations send? =
The request contains Security Check findings and six setup fields: server type, config writability, rewrite presence, cache plugin presence, security mode and mapped file count.

= Does WP Ghost work without AI Security Explanations? =
WP Ghost's local Security Check, firewall, path controls and **Ghost Doctor** work without using **AI Security Explanations**.

= Can I use WP Ghost alongside Wordfence, Sucuri or Solid Security? =
WP Ghost supports use alongside these security plugins; review overlapping login, firewall and URL settings, then test your site's forms.

= Will changing WordPress paths affect SEO? =
WP Ghost path changes target system URLs rather than post permalinks, but blocked assets or crawler rules can affect search access. Run Frontend Check and verify public pages after changes.

= My theme CSS is broken after saving new paths. What should I do? =
Open **WP Ghost > Level of Security** and click **Start Diagnosis** so **Ghost Doctor** can test asset URLs and supported repairs.

= I forgot my custom login URL. How do I get back in? =
Use the **Safe URL** in your saved recovery file, or rename `/wp-content/plugins/hide-my-wp` through FTP/SFTP to deactivate WP Ghost and restore its default login route.

= Does WP Ghost support WordPress Multisite and Nginx? =
WP Ghost supports Multisite and generates Nginx rewrite rules, which may need your host to apply them.

= Can my host restrict custom WordPress paths? =
Managed hosts can restrict rewrite rules, so check your host's requirements before changing `wp-admin` or `wp-login.php`.

= How do I change paths inside the wp-admin dashboard too? =
Add `define('HMW_ALWAYS_CHANGE_PATHS', true);` to `wp-config.php` and save your WP Ghost settings after backing up the configuration file.

= Can I block AI crawlers and still appear in AI search? =
WP Ghost Premium includes crawler controls, but blocking search crawlers such as PerplexityBot can limit discovery in their services. Review the selected rules before enabling **AI Copyright Protection**.


== Changelog ==

= 7.2.01 (29 Dec 2026) =
* New - Malware Scan: find and clean malware from the WP Ghost menu
* New - Security Check counts your last Malware Scan in the security score
* New - Overview shows the status of each feature, with filters
* New - One click installs WP Ghost again when a plugin file is missing
* New - AI assistants can read the Malware Scan result and the open security problems
* Update - WP Ghost pages show only WordPress and WP Ghost messages
* New - IP lockouts can grow for repeated wrong logins: 15 minutes, 1 hour, 1 day
* New - Hosting companies can turn on the protection for new sites with WP-CLI
* Update - New installs start with the growing IP lockouts
* New - Path rules and setup steps for Caddy, FrankenPHP and Lighttpd servers
* Update - Path changes with WP-CLI and on SpinupWP clear the page cache
* Update - Deactivating with WP-CLI also removes the server rules
* Update - The Threats Log records attacks from the first visit on new sites
* Update - Compatibility with WooCommerce on the two-factor login page
* Update - Compatibility with JCH Optimize 7
* Update - Captcha shortcode works with Cloudflare Turnstile and Google reCAPTCHA V2
* Update - Temporary Login pages fit phone screens
* Update - Firewall check for missing PHP files also reads encoded names
* Update - Custom paths also apply to the WordPress speculation rules
* Update - Hide Theme Names also covers the theme name in the body classes
* Update - Security Check repairs work on more server and database setups
* Update - File permission repairs keep stricter settings of private files
* Update - Security Check shows the new result and score right after each repair
* Update - Crawlers you block can still read robots.txt and its Disallow rules
* Update - Failed XML-RPC logins count once towards the login limit
* Update - wp-config.php is in the default list of Hide Common Files
* Update - Security Check shows which repairs are in Premium
* New - Connect your free account with Google, GitHub or your email
* New - Disconnect or change your account from Backup/Restore
* Update - Security update: the firewall checks forms and addresses for more attack types

= 7.1.03 (25 Dec 2026) =
* Update - Security update for the two-factor login step
* Update - The 2026 Ghost Firewall also checks forms and cookies for SQL and commands
* Update - Form messages about code and file paths pass the firewall
* New - Install the free WP Ghost Malware Scan with one click
* Update - Clearer lists in the login page messages
* Update - New texts translated in 15 languages

= 7.1.02 (21 Dec 2026) =
* Update - The connection notice shows the reason under Show details
* New - Send yourself a test email before you use 2FA email codes
* Update - Confirmation messages open in the WP Ghost style
* New - Refuse leaked passwords and require strong ones for the roles you choose
* New - Email alert when the WP Ghost rules in the config file change
* New - Show the security score on the dashboard to the roles you choose
* Update - Works next to WP Adminify's new admin screens
* Update - Security update: the firewall also checks WooCommerce AJAX requests
* Update - Security update: two-factor login keeps only hashed login data
* Fix - An expired two-factor step returns to the login form with a message
* New - Backup codes for users who sign in with a passkey
* Update - Force 2FA Setup with no role selected applies to staff roles
* Update - Scheduled tasks and AI sign-in checks use the custom login address
* New - Optional read-only access for AI assistants through MCP plugins
* New - Option to turn off the WordPress 7.2 random post address
* Update - Wordfence's pre-scan test works with a changed admin path
* Update - wp-cron.php stays reachable for Site Health and system cron
* Update - Preset 3 turns on two-factor login
* Fix - Hide Admin Toolbar roles apply only when the option is on
* Update - Server type constant supports hosts that run Apache behind Nginx
* Update - Text Mapping keeps the type of JSON-LD and other data scripts
* Update - Scheduled tasks keep running on sites that use the FTP filesystem
* Fix - Admin pages load when each user picks a passkey or email code
* Fix - Comments post normally with a custom comments path
* Update - Works next to the Two Factor plugin's own login codes

= 7.1.01 (8 Dec 2026) =
* New - WP-CLI commands to set up, copy and recover WP Ghost: wp hmwp
* New - Cloudflare Turnstile option in Brute Force protection
* Fix - Lost password and sign-up captcha loads with login protection off
* Fix - MainWP child sites can install uploaded plugins with hidden paths
* Update - Optional review request on WP Ghost pages after two weeks

= 7.0.23 (30 Nov 2026) =
* Update - Security update: Checkout Protection verifies WooPay checkout requests
* Update - Security update: 2026 Ghost Firewall checks backslash file paths
* New - 2026 Ghost Firewall rules for the November attack patterns
* Fix - WPS Hide Login keeps a working login page after activation
* Update - Plugin changelog files are hidden like readme files
* Fix - User Events records logins from WooCommerce, Bricks and other forms
* Fix - Temporary accounts login message shows the right text in every language
* Update - Free activation comes with Lite Mode to back up your login path
* Fix - 2FA after Bricks and other AJAX logins accepts the code
* Update - Compatibility with ActivityPub author profiles for fediverse followers
* Update - Compatibility with The Newsletter Plugin open and click links
* New - Security Check shows Security Headers that don't reach visitors
* Fix - Lost password and register links keep their redirect address
= 7.0.22 (27 Nov 2026) =
* New - Math and reCAPTCHA checks on Bricks login, lost password and sign-up forms
* New - Math and reCAPTCHA checks on Essential Addons Login | Register forms
* New - Math and reCAPTCHA v2 checks in the Blocksy account login window
* New - 2FA code step after Bricks, Essential Addons and Blocksy logins
* Update - Builder forms with their own reCAPTCHA, hCaptcha or Turnstile keep only theirs
* Fix - Page builder lost password forms work with Math on
* Fix - Restore Backup brings back the blocked countries, IP and path lists
* Fix - Buttons inside WP Ghost notices show their labels
* Fix - The visitor IP is read behind Cloudflare over IPv6
* Fix - InMotion, Bitnami, GoDaddy and Local presets write the server rules
* Fix - A Server Type that does not match the server keeps the paths working
* Fix - Checkout Protection also covers the WooCommerce block checkout
* Update - Checkout Protection counts only unpaid attempts and declined cards
= 7.0.21 (24 Nov 2026) =
* Update - Security update: hidden paths cover every spelling of an address
* Update - Security update: Hide Old Paths accepts real WordPress login cookies only
* Update - Security update: whitelisted paths match from the site root
* Update - Security update: login limits count sign-ins sent at the same time
* Update - Security update: Magic Link emails are limited per address
* Update - Security update: temporary users keep to their own account
* Update - Security update: connection replies show text only
* Update - Security update: Ultimate Member sign-up form checks the math answer first
* Update - Custom login and admin paths stay private in visitor pages
* New - 2026 Ghost Firewall rules for the newest attack patterns
* Update - Firewall patterns stay fast on very long query strings
* Update - Hide /admin, /login and /dashboard leave nested pages like /shop/admin/ open
* Update - Hide upgrade.php on the old admin path on Apache servers
* Update - Disable Embeds also closes the oEmbed REST route
* Fix - Robots.txt keeps the default admin lines with custom paths
* Update - Meta descriptions that mention WordPress paths keep their exact text
* Update - Updates from older versions keep your current settings
* Update - Hidden login and admin paths stay hidden on every network site
* Fix - Network database updates run with a custom admin path
* Fix - Network updates write the new server rules from any site
* Fix - One login opens every subsite dashboard on a network
* Update - Missing core files on Apache networks return the 404 page
* Update - Uninstall removes the plugin data from every network site
* Update - Uninstall also removes the security threats log table
* Update - Deactivation also removes the scheduled tasks
* New - Notice when the selected Server Type differs from the server
* Update - Server Type works with Cloud Panel and Local on NGINX
* Update - X-Powered-By header is fully removed on NGINX
* Update - Temporary Login users open the dashboard when 2FA setup is required
* Update - Login error keeps its WordPress code with the attempts left notice
* Update - Change Paths saves with a custom path set in an older version
* Update - Settings screens fit phones, dark mode and right-to-left languages
* Update - Help links and labels match the current settings
* Update - Change Paths keeps the full Hide Common Files list on every save
= 7.0.20 (20 Nov 2026) =

* Update - Security update: file delivery follows the server folder rules
* Update - Security update: faster firewall checks on long requests
* New - Firewall rules in the NGINX config file
* Update - Firewall levels carry compatibility rules for common plugins
* Update - Minimal firewall moves to Medium for better protection
* Update - Firewall rules stay in the server file in default mode
* Update - Hide Old Paths covers CSS and JS files like style.min.css
* Update - New paths also apply to inline scripts, encoded settings and cached CSS
* Update - Change Paths in Cached Files works only inside cache folders
* Update - Compatibility with WP-Optimize, Breeze, Hummingbird, Jetpack Boost, Divi and LearnPress
* Update - Firewall rules update on the first admin visit after an update
* Update - Custom admin path keeps visitor AJAX calls working
* Update - Author IDs stay hidden; admin author filter works
* Update - NGINX text mapping serves mapped CSS and JS files
* Update - Visitor AJAX calls work with Prevent Broken Website Layout
* Update - Speculative loading rules keep page links intact
* Update - Translations cover the new texts
* Update - Cache clear also empties page cache plugins
* Update - Help links open on wpghost.com
* Update - Hide Paths in Robots.txt covers custom admin and login paths

= 7.0.19 (12 Nov 2026) =

* Update - Security update: two-factor login also covers XML-RPC sign-ins when Disable XML-RPC Access is off
* Update - Security update: safer output rewriting for page content
* Update - Security update: removed a debug output
* Update - AI assistant sign-ins work with any MCP plugin on the common path
* Update - Security update: visitor IP checks behind proxies and CDNs
* Update - Security update: captcha and lockout on every login form
* Update - Security update: temporary logins and passkey sign-ins
* Update - Security update: activity log, settings restore and WooCommerce downloads
* New - Visitor IP Header option for sites behind their own proxy
* Update - Compatibility with membership plugins, Elementor Pro login and Tutor LMS
* Update - Compatibility with SiteGuard, MemberPress and Theme My Login
* Update - Magic Link works next to membership plugin login forms
* Update - Pages named login keep their own address in SEO plugins
* Update - Translations cover the new texts

= 7.0.18 (9 Nov 2026) =

* Update - Two-factor login falls back to a method the user has set up
* Update - Plugins page asks before deactivating, which resets the settings
* Update - Text Mapping keeps pages scrolling on sites that load Bootstrap
* Update - Upgrade popup lists the Premium features and pricing
* Update - Rollback card installs the current or a previous stable version
* Update - AI assistant sign-ins work with Squirrly SEO, WP Rocket and Imagify
* Update - Security update: Trust this browser uses a secure cookie for 30 days
* Update - Firewall protects sites whose proxy hides the visitor IP
* Update - Translations cover the new texts

= 7.0.17 (5 Nov 2026) =

* Update - Two-factor login reads the real visitor IP behind a proxy
* Update - Hide IDs from META Tags keeps the template IDs WooCommerce needs
* Update - Mapped CSS and JS files load in full on the first visit
* Update - Header Security drops the deprecated X-XSS-Protection header
* Update - Nginx setup notice appears only when there are rules to add

= 7.0.16 (28 Oct 2026) =

* Update - Whitelisted IPs are trusted across all firewall rules
* Update - Firewall path checks respect custom admin and login paths
* Update - Path settings reject weak or duplicate custom names so every path stays safe and unique
* Update - Remove Unsafe Headers moved to the Header Security section
* Update - Cleaner firewall settings layout on mobile

= 7.0.15 (26 Oct 2026) =

* New - 2026 Ghost Firewall: the new firewall generation with the latest 2026 threat protection, covering admin-ajax, the REST API, file uploads and more
* Update - The plugin verifies the SSL certificate on its own path and security check requests
* Update - Firewall checks comment and form submissions on levels 3 and 4
* Update - Password and payment fields stay private in the threat log
* Update - Country database saved in the uploads folder and downloaded in the background
* Update - Security Check warns about PHP2Shell
* Update - Translated the new texts in all bundled languages

= 7.0.14 (14 Oct 2026) =

* Update - Security update: Hide Source Map References works only inside inline scripts and styles
* Fix - Firewall level 2 no longer blocks visitors from Facebook, Instagram and Google Ads when the fbclid or gclid token contains x1b, x20 or null.
* Fix - Firewall level 4 checks its short malware-name list on the URL path only, so random fbclid and gclid tokens no longer match it.
* Fix - Whitelisting a firewall rule now skips only that rule, and the other rules still check the request.
* Fix - The two-factor and Magic Login screens no longer stop with a PHP error on WordPress versions before 6.4.
* Update - Translated the new texts in all bundled languages: Arabic, Chinese, Dutch, Finnish, French, German, Indonesian, Italian, Japanese, Portuguese, Romanian, Russian, Spanish and Turkish.

= 7.0.13 (3 Oct 2026) =

* New - Weekly email summary of blocked threats, logins and blocked IPs. Turn it on or off in Advanced, Notifications.
* New - Check your reCAPTCHA keys on the Brute Force page without logging out.
* New - WooCommerce checkout protection limits repeated checkout attempts and failed payments from the same IP, to stop card testing.
* New - Email alert when the activity log or the threats log is turned off.
* Update - reCAPTCHA v2 keeps the login button disabled until the box is checked.
* Update - Right-click, copy and paste protection now skips form fields, so visitors can fill and paste in forms.
* Update - Firewall and brute force now run on requests with an unverified login cookie, so a forged cookie cannot skip them.
* Update - 6G firewall now also checks the query string on browser requests.
* Update - The login math question uses a one time token, so an answer cannot be reused.
* Fix - Temporary Login and Magic Login links expire correctly on PHP 8.
* Fix - A corrupted firewall whitelist no longer causes a fatal error.

= 7.0.12 (29 Sept 2026) =

* New - Random Static Number now has a Random Number Type option: a random version for each file that changes when the file version changes
* Fix - reCAPTCHA V3 and Enterprise now add their token to login forms built with page builders like Elementor
* Fix - reCAPTCHA V3 and Enterprise no longer change or resubmit other forms on the same page
* Fix - With WooCommerce Support turned off, the WooCommerce login is no longer refused with "Invalid ReCaptcha"
* Fix - CSS and JS files served by the plugin now send a valid Content-Type header
* Fix - Random Static Number no longer saves a new number in the database on every page view of a logged in user
* Fix - Hide Source Map no longer cuts off the page when a cache plugin like LiteSpeed Cache minifies the HTML

= 7.0.11 (10 September 2026) =

* Update - Security update: the WooCommerce AJAX and API exceptions now confirm the request names a real WooCommerce action and arrives on the WooCommerce endpoint, and no longer reveal a hidden URL
* Fix - The custom REST API path is now used during scheduled tasks, so plugins that renew a connection in the background, like FluentSMTP with Microsoft 365, no longer fail

= 7.0.10 (2 September 2026) =

* Update - Security update: the compatibility exceptions for WooCommerce, WPML and MainWP now confirm the request really comes from those plugins before the plugin steps aside
* Update - Security update: compatibility paths are matched from the site root, so an address that only contains a known path no longer matches
* Update - Security update: the iThemes/Solid Security loopback exception now requires that plugin to be active and a matching verification value
* Update - Security update: Temporary Login and Magic Login make the login page reachable only once the token matches a real user
* Update - Security update: the page builder preview exception now requires editing rights, and the logged in check during early load is stricter
* New - One click login support for the hosting panels: Softaculous (cPanel, CentOS Web Panel, DirectAdmin, Webuzo, Plesk) and aaPanel WP Toolkit
* Update - Security update: hardening for the way the plugin resolves and handles the current request
* Fix - CSS and JS are compressed only with what the browser actually accepts, instead of always answering compressed
* Fix - Compressed responses now use gzip, which every browser and CDN reads the same way
* Fix - Static files and the REST API path are now handled correctly when your site is reached on an alias domain
* Fix - REST API responses handled by the plugin no longer carry compression headers that do not match the returned content
* Fix - LiteSpeed: the QUIC.cloud address list is refreshed on its own and no longer kept forever, so QUIC.cloud keeps working as their addresses change
* Fix - LiteSpeed: the QUIC.cloud addresses are loaded even when the plugin settings have not been saved since LiteSpeed was installed
* Fix - Defender Security: the free edition of the plugin is now recognized, not only the Pro edition
* Fix - Ghost Doctor no longer reports the CSS and JS files as not loading when Text Mapping in CSS and JS files is on and WordPress serves those files on purpose
* Fix - Ghost Doctor now checks the REST API path the way WordPress answers it, instead of reporting a working REST API as missing
* Fix - Changing the REST API path takes effect on save, without having to open Settings > Permalinks and save again
* Fix - No longer stops with a fatal error on servers where the getallheaders() function is missing
* Fix - Frontend Check no longer shows the word "undefined" at the end of the results when a path or an asset fails
* New - New hmwp_files_allowed_hosts, hmwp_files_request_headers, hmwp_files_response_headers, hmwp_files_skip_headers, hmwp_files_cache, hmwp_files_cache_dir and hmwp_files_cache_lifetime filters for developers

= 7.0.09 (17 August 2026) =

* New - AI Security Explanations in WP Ghost Premium: every finding on the Security Check page explained for your own website, in plain language
* New - AI Security Explanations rank your findings by what actually exposes your site, using your server type, your rules and your security mode
* New - A plain-language summary of your whole website, above the list of what to fix
* New - Open Details on any finding to read why it matters on your server and what an attacker would do with it
* Fix - Fix it now works for the Security Check tasks that change a plugin setting, such as Hide Old Paths, Hide Common Files, Hide wp-login and Disable XML-RPC
* Fix - Fix it no longer answers with "Ajax is not loading correctly. Clear all cache and try again." after the paths have been changed
* Fix - The Security Check summary now shows whether your paths are working instead of always reporting that they have not been checked
* Update - Published a coordinated vulnerability disclosure policy (SECURITY.md), a list of the third-party components we bundle (sbom.json), and a declared 5 year security update period

= 7.0.08 (27 July 2026) =

* New - Ghost Doctor: finds what is breaking your paths and repairs it in one click
* New - Ghost Doctor can switch to protection that needs no server rules when your server will not serve them
* New - Security Check now opens with one prioritized list of what to fix first
* New - Change Paths shows one card after a path change instead of three
* Fix - Security Check no longer reports wp-content, the login path or the admin path as visible on sites that are hiding them correctly
* Fix - Frontend check no longer reports a failure when Disable REST API Access is on
* Fix - Open on a failing path check no longer leads to a 404 while the new paths are not working yet
* Fix - Security Tasks no longer shows an empty table when every task passed
* Fix - Last check now shows how long ago the scan ran, not a clock time

= 7.0.07 (20 July 2026) =

* Security - Two-Factor Authentication settings are now bound to the account they belong to, so the 2FA method, authenticator, email codes, backup codes and passkeys can only be managed by the account owner or by an administrator allowed to edit that user
* Security - Passkey enrollment is now always self-service, corresponding to the device the passkey is created on
* Security - Temporary Login updates and deletions now apply only to temporary accounts, so regular accounts are never affected from this screen
* Security - The role assigned to a temporary login is now validated and can never grant more capabilities than the user creating it already has
* Security - Magic Login links now require the same permissions as the screen they are offered from

= 7.0.06 (15 July 2026) =

* Fix - Editing a custom post type that uses the built-in Categories/Tags taxonomy no longer crashes the Block Editor
* Fix - Block Editor no longer crashes with "Cannot read properties of undefined" when Hide User Enumeration is on
* Fix - Settings page navigation menu no longer loses its layout on sites where another plugin or theme restricts the allowed HTML tags

= 7.0.05 (08 July 2026) =

* New - Force 2FA Setup: require selected user roles to set up Two-Factor Authentication before they can access the dashboard, with a guided setup screen shown right after login
* Fix - Temporary Login page no longer triggers a fatal error when opened for a user that was deleted or expired
* Fix - Two-Factor email setup and Magic Login no longer emit PHP warnings when the requested user no longer exists
* Fix - WP-CLI commands no longer emit a PHP 8.5 "Undefined array key hostname" warning
* Fix - Settings page navigation menu no longer loses its layout on sites where another plugin or theme restricts the allowed HTML tags; the menu now keeps its own classes and attributes regardless of the site's wp_kses filters

= 7.0.04 (29 June 2026) =

* New - Frontend Check now also verifies the theme's CSS and JS files load, catching a broken layout on pages that still return 200
* New - Detects when CSS/JS/font files load through WordPress instead of the server config, falls back to safe paths and warns you on the settings page
* Update - Redesigned the Frontend Check results into clear, uniform rows that stay readable with long URLs

= 7.0.03 (02 June 2026) =

* Fix - WPML/Polylang with a custom or renamed REST API path: WPML Advanced Translation Editor and other REST API calls no longer fail with a network error in the admin
* Fix - REST API requests made through the ?rest_route= form are no longer mistakenly treated as normal page requests and blocked
* Fix - Renamed REST API path: legacy, cached and external clients still calling the default wp-json path are now recognized correctly instead of being 404'd
* Fix - Compatibility module for WPML: the Advanced Translation Editor sync routes and WPML/ICL admin-ajax requests are no longer rewritten with the active language prefix
* Fix - Some sites could show a blank page when source code optimization was enabled; the header/tag find & replace is now fail-safe and never blanks the output on a regex error
* Fix - Prefetch/speculation rules cleanup now removes the wp-admin and wp-*.php entries without leaving the rules JSON invalid
* Security - Hardened REST API detection: the firewall can no longer be bypassed by appending /wp-json/ (or ?rest_route=) to the query string of another request
* Security - Brute force protection also covers REST API Application Password authentication
* Security - Fixed unauthenticated Open Redirect via the redirect_to parameter on the custom logout URL.

= 7.0.02 (11 May 2026) =

* Fix - Compatibility with WPML and Polylang: static asset URLs (wp-content, wp-includes) no longer get the language prefix prepended (e.g. /en/wp-content/...) when "Change Relative URLs to Absolute URLs" is enabled
* Fix - Password-protected pages (built-in WordPress post password) now submit correctly on Nginx and other servers without server-level rewrites when the login URL is customized
* Fix - Refreshed knowledge base links across admin notices to point to the new documentation
* Fix - Minor bugs and typos

= 7.0.01 (15 April 2026) =

* Update - Added the option to roll back to the last stable version in the Backup/Restore page
* Fix - Corrected the colors in the dark mode style
* Fix - Rewrite rules not correctly displayed in the notification bar when rules must be added manually to the server config
* Fix - Typos and minor bugs

Older versions are listed in the full changelog: https://wpghost.com/kb/changelog/
