# Personas run: bug-hunter on src/

> Created: 2026-12-28 08:56 (local)
> Status: Done
> Findings: ../2026-12-28T0856--personas-src-bug-hunter-review.md

Actionable: 9. Debt: 2. Changes: 0 (default mode, nothing fixed).

## Findings

### Account run silently skips every zone after the 20th

- **Class**: Actionable (not fixed, report-only run)
- **Persona**: 4, 7
- **What**: getZones() calls listZones() with no arguments. The SDK default is page 1 with 20 zones, and no further page is requested.
- **Where**: src/AccountFlattener.php:45-48, 69; default in vendor/cloudflare/sdk/src/Endpoints/Zones.php:97-101
- **Why**: On larger accounts the remaining zones keep stale SPF records with no warning. An excluded or ordered zone beyond the first page is also never seen.
- **How**: Loop over pages with per_page 50 (the documented maximum) until result_info.total_pages is reached, and merge the results.
- **Priority**: High
- **Effort**: Low
- **Evidence**: Run offline: 25 zones listed, 20 processed. The 50 maximum comes from the Cloudflare API docs.

### Unrelated TXT record at a sub-record name is overwritten

- **Class**: Actionable (not fixed, report-only run)
- **Persona**: 6
- **What**: For spf1.<zone> and the others, getDnsTxtSearch($domain) runs without a content filter. A single TXT record of any kind at that name is treated as the old SPF chunk and replaced.
- **Where**: src/ZoneFlattener.php:156-157, 81-98, 196-199
- **Why**: A production DNS record can be destroyed, and the old value is not logged.
- **How**: Search sub-records with the 'v=spf1' filter, as the primary search does at line 165. Also refuse to update a record whose unquoted content does not start with v=spf1.
- **Priority**: High
- **Effort**: Low
- **Evidence**: Run offline: '"google-site-verification=KEEP"' at spf1.a.com became 'v=spf1 ip4:1.2.3.4'.

### One failing zone stops all remaining zones

- **Class**: Actionable (not fixed, report-only run)
- **Persona**: 5
- **What**: The account loop has no error handling per zone.
- **Where**: src/AccountFlattener.php:87-95
- **Why**: A typo in one stub, or one failed DNS lookup, leaves every later zone unflattened.
- **How**: Catch \Throwable per zone, log it as error with the zone name, continue, and throw one summary exception after the loop so the command still exits non-zero.
- **Priority**: High
- **Effort**: Low
- **Evidence**: Run offline: an invalid stub in a.com left b.com unstarted with 0 writes.

### Included domains that use a or mx produce a wrong SPF record

- **Class**: Debt (not fixed, report-only run)
- **Persona**: 4
- **What**: toFlatRecord() uses includes-only mode. The dependency keeps 'a' and 'mx' from an included domain as plain text, so in the result they refer to the zone itself, not to the included domain.
- **Where**: src/ZoneFlattener.php:131-132; cause in vendor/midweste/spf-lib-flattener/src/RecordFlattener.php:113-117, 152-172
- **Why**: Servers of the included sender lose authorization and can fail SPF, while the zone's own A and MX hosts gain it. It is debt because the fix belongs in the midweste/spf-lib-flattener package.
- **How**: 1. In RecordFlattener::flattenInclude(), resolve a, mx and ptr of the included domain to IPs by turning includes-only off for nested records. 2. Use the mechanism's own domain spec instead of the current domain in flattenA() and flattenMx(). 3. Follow a redirect inside an include. 4. Release, update the lock file, and add a test with an include that uses a and mx.
- **Priority**: High
- **Effort**: Medium
- **Evidence**: Run with intercepted DNS: include:inc.test with 'v=spf1 a mx ip4:5.5.5.5 -all' gave 'v=spf1 a mx include:spf1.a.com -all' for a.com. Steps 2 and 3 were only read.

### A stub without IP addresses never updates the live SPF record

- **Class**: Actionable (not fixed, report-only run)
- **Persona**: 6
- **What**: flatten() stops when fewer than two records come back. That covers both 'no stub' and 'a valid stub that needs no splitting'.
- **Where**: src/ZoneFlattener.php:145-149
- **Why**: After removing the last include or IP from the stub, the old primary stays live and keeps authorizing removed senders. The log only says splitting was not needed.
- **How**: Return early only for an empty result. When 'primary' exists, always write it, with or without sub-records.
- **Priority**: High
- **Effort**: Low
- **Evidence**: Run offline: stub 'v=spfmaster mx -all' with an older primary gave 0 writes.

### Library use as documented crashes without a logger

- **Class**: Actionable (not fixed, report-only run)
- **Persona**: 2
- **What**: `$logger` is null until setLogger() is called, and both flatteners log on their first line.
- **Where**: src/Traits/ChannelLogger.php:12, 33-36, 92-162; first calls at src/ZoneFlattener.php:141 and src/AccountFlattener.php:86
- **Why**: The README library examples end in a fatal error.
- **How**: Return a Psr\Log\NullLogger from logger() when none is set, and make all level methods call logger().
- **Priority**: High
- **Effort**: Low
- **Evidence**: Run offline for both classes: 'Call to a member function log() on null'.

### SSL setting none enables implicit TLS

- **Class**: Actionable (not fixed, report-only run)
- **Persona**: 2
- **What**: The map sends 'none' to PHPMailer::ENCRYPTION_SMTPS, the same value as 'ssl'.
- **Where**: src/Logger/Email.php:16-20, 109
- **Why**: A plain SMTP server cannot be used, although the README documents 'none'.
- **How**: Map 'none' to '' and set `$mail->SMTPAutoTLS = false` for it.
- **Priority**: Medium
- **Effort**: Low
- **Evidence**: Run offline: none resolves to 'ssl'.

### notifications.enabled is ignored

- **Class**: Actionable (not fixed, report-only run)
- **Persona**: 1
- **What**: No code reads the documented `enabled` flag.
- **Where**: src/Command/AbstractCommand.php:45-52; src/Command/AccountFlatten.php:36-42
- **Why**: Setting it to false still sends mail.
- **How**: Return [] from getNotificationChannels() when enabled is false.
- **Priority**: Medium
- **Effort**: Low
- **Evidence**: Run offline with enabled false: an SMTP connection was attempted against a closed local port.

### Mail failure in a destructor escapes the command

- **Class**: Actionable (not fixed, report-only run)
- **Persona**: 8
- **What**: Email sends in __destruct() and throws when SMTP fails. This happens after execute() has produced its result, outside its try block.
- **Where**: src/Logger/Email.php:27-47, 123-125; src/Command/AccountFlatten.php:28-60
- **Why**: A mail outage turns a successful DNS run into a crash, and the DNS result is masked.
- **How**: Add an explicit flush() that the command calls inside its own try/catch, and report a mail failure to the console. Remove the destructor.
- **Priority**: Medium
- **Effort**: Medium
- **Evidence**: Run offline: RuntimeException escaped CommandTester after 'Finished account spf flattening'.

### Quoted TXT content is seen as changed on every run

- **Class**: Actionable (not fixed, report-only run)
- **Persona**: 3
- **What**: The stub is unquoted before use, but the existing record is compared raw with the new value.
- **Where**: src/ZoneFlattener.php:190, compare with 126
- **Why**: A record stored with quotes is rewritten each run, with needless API writes and false change messages.
- **How**: Compare `$this->txtRemoveQuotes($record->content)` with `$newContent`.
- **Priority**: Medium
- **Effort**: Low
- **Evidence**: Run offline: identical but quoted content caused 2 writes. Cloudflare docs say quotes are added on save. That its API returns them is inferred from that and from txtRemoveQuotes().

### Cloudflare requests have no timeout

- **Class**: Debt (not fixed, report-only run)
- **Persona**: 5
- **What**: The SDK builds its Guzzle client without a timeout and offers no option for one. Guzzle waits without limit by default.
- **Where**: src/Traits/CloudflareApi.php:16-19; vendor/cloudflare/sdk/src/Adapter/Guzzle.php:25-29
- **Why**: A stalled connection can hang a cron run and allow runs to pile up. It is debt because the public getApiAdapter() declares the concrete SDK class as its return type.
- **How**: 1. Write an adapter that implements Cloudflare\API\Adapter\Adapter with timeout and connect_timeout set. 2. Change getApiAdapter() to return the Adapter interface. 3. Record the signature change in the release notes.
- **Priority**: Medium
- **Effort**: Medium
- **Evidence**: Read only, in the SDK source.

## Accepted

- Exit code 0 when a zone has no stub: the run logs a warning and an account may contain zones without mail.

## Skill checklist

| Item | Verdict | Evidence |
| --- | --- | --- |
| Reproduced before reporting | pass with exceptions | 10 of 11 run offline (the include bug with intercepted DNS); the timeout was only read |
| Null values | fail | ChannelLogger logger |
| Wrong types or coercion | pass here | Looser checks belong to input guarding |
| Race conditions | n/a in process | Overlapping runs are left to the poka-yoke row |
| Missing error handling | fail | Account loop, mail destructor |
| Incorrect logic | fail | count < 2, unfiltered search, raw comparison |
| Off by one or page | fail | listZones default |
| Regression test | fail | No suite, filed in the clean-code row |

## Per-persona summary

| # | Persona | Result |
| --- | --- | --- |
| 1 | Structure & Naming Architect | enabled flag ignored |
| 2 | Fresh Eyes & Clarity | Missing logger crash, ssl none |
| 3 | Consistency & Long-Term Maintenance | Quoted comparison |
| 4 | Contracts & Compatibility | 20-zone limit, wrong a and mx |
| 5 | Security & Resilience | Zone failure stops the run, no timeout; no token leak found in traces by reading |
| 6 | Data Integrity Guardian | TXT overwrite, stale primary |
| 7 | Scale & Performance | Confirmed the 20-zone limit |
| 8 | Ops/SRE | Mail failure escapes |
| 9 | Developer Experience Advocate | Nothing new |
| 10 | Testing Expert | Nothing new |

## QA and risk

- `php -l` on all 9 src files and the bin file: no syntax errors (PHP 8.3.38).
- No test suite, linter or static analysis config exists, so nothing else could run. Coverage is 0 percent.
- Risk estimate, from a token count at 0 percent coverage:

```
CRAP(0% cov)=132 cc=11 lines=25 Email.php::setSettings:54
CRAP(0% cov)=72 cc=8 lines=24 ZoneFlattener.php::addUpdateRecord:176
CRAP(0% cov)=72 cc=8 lines=20 AccountFlattener.php::flatten:67
CRAP(0% cov)=42 cc=6 lines=22 ZoneFlattener.php::flatten:138
CRAP(0% cov)=42 cc=6 lines=18 AccountFlatten.php::execute:28
CRAP(0% cov)=20 cc=4 lines=11 Email.php::__destruct:27
CRAP(0% cov)=20 cc=4 lines=10 ZoneFlattener.php::getDnsTxtSearch:81
CRAP(0% cov)=20 cc=4 lines=8 ZoneFlattener.php::txtRemoveQuotes:100
```

## Limits

- No real API call and no mail delivery. SMTP was pointed at a closed local port.
- How the live API returns quoted TXT content was not observed.
