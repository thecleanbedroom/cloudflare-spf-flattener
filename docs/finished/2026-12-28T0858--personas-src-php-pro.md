# Personas run: php-pro on src/

> Created: 2026-12-28 08:58 (local)
> Status: Done

Actionable: 6. Debt: 0. Changes: 0 (default mode, nothing fixed).

## Findings

### Text in a log message can crash the console logger

- **Class**: Actionable (not fixed, report-only run)
- **Persona**: 5, 8
- **What**: MultiOutput passes messages to writeln() unescaped. Symfony reads tags in them, and a mismatched tag throws.
- **Where**: src/Logger/MultiOutput.php:49; reached from src/Command/AccountFlatten.php:57 and src/Command/ZoneFlatten.php:42
- **Why**: Messages can hold text from the API or DNS. In the critical handler the logger's own exception would replace the real error, and later loggers would get nothing.
- **How**: Wrap the formatted line in OutputFormatter::escape(), or call writeln() with OutputInterface::OUTPUT_RAW.
- **Priority**: Medium
- **Effort**: Low
- **Evidence**: Run offline: 'value <info>x</error> y' threw 'Incorrectly nested style tag found'. No real API message with such tags was seen.

### The zone id is looked up again for every record operation

- **Class**: Actionable (not fixed, report-only run)
- **Persona**: 7
- **What**: Each search and each write calls listZones() for the same zone, with a new HTTP client per call.
- **Where**: src/ZoneFlattener.php:35-38, 93, 178; src/Traits/CloudflareApi.php:16-38
- **Why**: More than half of the requests in a run are repeats. New clients also prevent connection reuse.
- **How**: Store the zone id and the adapter in properties on first use.
- **Priority**: Medium
- **Effort**: Low
- **Evidence**: Counted offline in runs with no changes: 1 sub-record took 8 requests with 5 zone lookups, 2 took 11 with 7. Time was not measured.

### An invalid API response becomes null and fails later

- **Class**: Actionable (not fixed, report-only run)
- **Persona**: 5
- **What**: listRecords() reads properties from json_decode() without checking the result.
- **Where**: src/ZoneFlattener.php:75-77
- **Why**: A 200 response with a non-JSON body gives two PHP warnings and a null result. The caller then fails in count() with an unrelated TypeError.
- **How**: Check that the decoded body is an object with an array `result`, and throw an exception that names the endpoint. JSON_THROW_ON_ERROR needs PHP 7.3.
- **Priority**: Medium
- **Effort**: Low
- **Evidence**: Run offline with an HTML body: result null. The TypeError in count() is inferred from PHP 8 behavior.

### All flattener failures are plain exceptions

- **Class**: Actionable (not fixed, report-only run)
- **Persona**: 3
- **What**: ZoneFlattener and CloudflareApi throw \Exception for missing zones, duplicate records and API errors.
- **Where**: src/ZoneFlattener.php:95, 159, 168, 209; src/Traits/CloudflareApi.php:30
- **Why**: Library callers can only tell causes apart by reading message text.
- **How**: Add one package exception that extends \RuntimeException, with a subclass only where a caller must react differently. Existing catch blocks for \Exception keep working.
- **Priority**: Low
- **Effort**: Low
- **Evidence**: Read only.

### Type declarations are incomplete

- **Class**: Actionable (not fixed, report-only run)
- **Persona**: 1, 2, 10
- **What**: Both Logger files lack strict_types. execute(), configure() and the ChannelLogger level methods have no return types.
- **Where**: src/Logger/Email.php:1; src/Logger/MultiOutput.php:1; src/Command/AccountFlatten.php:19, 28; src/Command/ZoneFlatten.php:19, 29; src/Traits/ChannelLogger.php:92-162
- **Why**: Seven of nine files are strict, so behavior differs between siblings. Newer Symfony versions need `: int` on execute().
- **How**: Add declare(strict_types=1), `: int`, and `: void`. All are valid in PHP 7.2.
- **Priority**: Low
- **Effort**: Low
- **Evidence**: File check run, signatures read. The Symfony remark is from general knowledge, not checked here.

### Mail is sent as iso-8859-1

- **Class**: Actionable (not fixed, report-only run)
- **Persona**: 9
- **What**: Email never sets CharSet, so PHPMailer uses its default.
- **Where**: src/Logger/Email.php:101-119
- **Why**: Non-ASCII text in errors or domain names is garbled in notifications.
- **How**: Set `$mail->CharSet = PHPMailer::CHARSET_UTF8;`.
- **Priority**: Low
- **Effort**: Low
- **Evidence**: Default read from the pinned PHPMailer 6.9.3 at run time. No mail was sent.

## Accepted

- PSR-3 placeholders are not replaced: the context is printed next to the message, so nothing is lost.
- No enums, match or typed properties: the declared PHP floor does not allow them.

## Skill checklist

| Item | Verdict | Evidence |
| --- | --- | --- |
| PHP version and constraints inspected | pass | composer.json >=7.2.5, CLI 8.3.38 |
| Generators for large streams | n/a | A handful of records per zone |
| Boundary input validated | fail | listRecords body |
| Strict typing | fail | Two files |
| Custom exceptions | fail | Plain \Exception |
| Measure before optimizing | pass | Requests counted |
| php -l | pass | All files |
| PSR-4 layout | pass | Namespaces match paths |

## Per-persona summary

| # | Persona | Result |
| --- | --- | --- |
| 1 | Structure & Naming Architect | Missing strict_types |
| 2 | Fresh Eyes & Clarity | Missing return types |
| 3 | Consistency & Long-Term Maintenance | Plain exceptions |
| 4 | Contracts & Compatibility | PSR-3 signatures fit, placeholders accepted |
| 5 | Security & Resilience | Markup crash, invalid body |
| 6 | Data Integrity Guardian | Nothing provable offline |
| 7 | Scale & Performance | Repeated zone lookups |
| 8 | Ops/SRE | Raises the markup finding |
| 9 | Developer Experience Advocate | Mail charset |
| 10 | Testing Expert | Supports the type finding |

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

- Whether the live API ignores the read-only fields sent back by the full-record PUT (src/ZoneFlattener.php:199) could not be tested without a write to production.
