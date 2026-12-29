Security Policy
===============

If you believe you've found a security issue in [Cerb](https://cerb.ai/) or Cerb Cloud, please notify us privately at: [team@cerb.ai](mailto:team@cerb.ai)

You may optionally encrypt your report with our PGP key at: https://keybase.io/wgm

No technology is perfect, and we believe that working with skilled security researchers across the globe is crucial in identifying weaknesses in any technology.

## Disclosure Policy
* Please let us know as soon as possible upon discovery of a potential security issue, and we'll make every effort to quickly resolve the issue.
* Provide us with a reasonable amount of time to resolve the issue before any disclosure to the public or a third-party.
* Make a good faith effort to avoid privacy violations, destruction of data, and interruption or degradation of our service. Only interact with accounts you own or with explicit permission of the account holder.
* At our discretion, we reward security-related bug bounties based on severity and responsible disclosure (see Bounties below).

## What to look for
* The usual culprits: XSS, CSRF, SQL injection, etc.
* Exfiltration of worker session cookies or CSRF tokens.
* Exfiltration of private information to unauthenticated third-parties (e.g. attachment contents, password hashes, OAuth tokens/credentials).
* Privilege escalation from worker accounts to administrator accounts.
* Authentication bypass in the web app or portals.
* Unexpected modification of records by unauthenticated third parties.

## Bounties
At our discretion, we reward valid reports based on their severity:

* **Critical:** An unauthenticated attacker (e.g. a website visitor, an email sender, or a self-registered portal contact) reads private data, takes over an account, or runs code. For example: SQL or template injection without a login, zero-click attacks through inbound email, portal account takeover, cross-tenant access on Cerb Cloud, or remote code execution.
* **High:** Privilege escalation, or an authenticated attack on the server or database. For example: a worker becoming an administrator, a portal contact becoming a worker, or authenticated SQL injection, code execution, or arbitrary file access.
* **Medium:** Limited unauthenticated issues, or attacks on the infrastructure. For example: CSRF on a sensitive action, SSRF to internal hosts or cloud metadata, an outsider receiving replies or data meant for someone else, session fixation, or brute-forcing two-factor codes.

**Not eligible:** Access-control gaps between workers in the same organization, and issues without real security impact. For example: a worker seeing or editing records outside their groups, previews or worklists that show extra rows, UI spoofing, missing headers, self-XSS, version disclosure, or anything that requires administrator rights. We still fix these as normal bugs, and we're glad to credit you in the changelog on request.

A few rules apply:
* One bounty per root cause. Several entry points or variants of the same issue are rewarded once.
* Only the first valid report of an issue is rewarded. Duplicates, and bypasses of a fix that hasn't been released yet, aren't eligible.
* A worker reading secrets (e.g. API keys, passwords, or session tokens) is only rated High when the report shows it leading to administrator or outside access.
* Issues that depend on a non-default or legacy plugin, or an unusual configuration, are rated lower within their tier.
* Issues that affect Cerb Cloud tenants are rated higher within their tier.
* A working proof of concept and a suggested fix can move a report up within its tier.

## Exclusions
While researching vulnerabilities, please refrain from:
* Denial of service
* Spamming
* Social engineering (including phishing) of Cerb staff, customers, or contractors
* Any physical attempts against Cerb property or data centers

## Out-of-scope
* Vulnerability reports from automated security scanners that lack a clearly defined security impact and proof of concept.
* Attacks that require direct access to the database.
* Unprotected web server access to the `/storage` directory due to neglecting our Security Best Practices <https://cerb.ai/docs/security/>.
* Reflected XSS in records, fields, and actions that only an administrator account could perform.
* XSS in any component that intentionally accepts HTML input from authenticated admin and worker accounts (e.g. automations, Custom HTML widgets on dashboards, conversational bots that respond with HTML/Javascript).

Thank you for helping keep Cerb and our users safe!