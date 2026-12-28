# Personas run: uncle-bob-craft on src/

> Created: 2026-12-28 08:57 (local)
> Status: Done
> Findings: ../2026-12-28T0857--personas-src-uncle-bob-craft-review.md

Actionable: 3. Debt: 2. Changes: 0 (default mode, nothing fixed).

## Findings

### Flatteners build their own API clients, so nothing can be substituted

- **Class**: Actionable (not fixed, report-only run)
- **Persona**: 7, 8, 10
- **What**: The CloudflareApi trait creates concrete SDK objects, AccountFlattener creates ZoneFlattener directly, and the record query code sits inside ZoneFlattener next to the splitting policy (Dependency Inversion, SRP).
- **Where**: src/Traits/CloudflareApi.php:16-38; src/AccountFlattener.php:93; src/ZoneFlattener.php:56-78
- **Why**: Tests, a dry run or a timeout need a subclass or a replaced SDK class. High-level policy depends on HTTP details.
- **How**: Create one class for the needed calls (list zones, find TXT records, create, update). Accept it as an optional last constructor argument, built from the token by default, so existing callers keep working. Pass it from AccountFlattener to ZoneFlattener.
- **Priority**: Medium
- **Effort**: Medium
- **Evidence**: Read. The offline harness for this sweep had to define the SDK adapter class before autoload.

### Email crashes when used as the PSR-3 logger it claims to be

- **Class**: Actionable (not fixed, report-only run)
- **Persona**: 4
- **What**: Email implements LoggerInterface through ChannelLogger, whose level methods forward to `$this->logger`. Email never has one. Only log() is usable (Liskov).
- **Where**: src/Logger/Email.php:11-13; src/Traits/ChannelLogger.php:92-162
- **Why**: Passing Email straight to setLogger() works only for log(). Any code calling warning() or error() on it fails. A NullLogger default alone would hide this by dropping messages.
- **How**: Let Email extend Psr\Log\AbstractLogger, which routes the level methods to log(), and keep only the buffer in a separate class or trait.
- **Priority**: Medium
- **Effort**: Low
- **Evidence**: Run offline: warning() gave 'Call to a member function log() on null'; log() stored 1 entry.

### Flatteners expose a log buffer API that never works

- **Class**: Debt (not fixed, report-only run)
- **Persona**: 2, 3
- **What**: ChannelLogger mixes forwarding to a logger with buffering and level filtering. Flatteners get logEntries(), logEntriesFiltered(), setLogLevel(), logLevel() and logLevels(), but only Email fills the buffer (ISP, SRP).
- **Where**: src/Traits/ChannelLogger.php:12-87; src/ZoneFlattener.php:14; src/AccountFlattener.php:12
- **Why**: Callers can set a level that has no effect and read an always empty log. It is debt because the methods are public.
- **How**: 1. Split the trait into a forwarding part for flatteners and a buffering part for Email. 2. Remove the buffer methods from the flatteners. 3. List the removal in the release notes.
- **Priority**: Low
- **Effort**: Low
- **Evidence**: Run offline: after setLogLevel('emergency') the logger still received 6 messages and logEntries() had 0.

### Public getApiAdapter() hands out an authenticated client

- **Class**: Debt (not fixed, report-only run)
- **Persona**: 4, 5
- **What**: getApiAdapter() is public on both flatteners. Commit d1d2d0f changed it from protected. The only callers are inside src.
- **Where**: src/Traits/CloudflareApi.php:16-19
- **Why**: Any holder of a flattener can make arbitrary calls with the token. It also ties the public API to an SDK class. It is debt because narrowing visibility breaks outside callers, if any.
- **How**: 1. Check dependent projects for calls. 2. Make the method protected. 3. Note it in the release notes.
- **Priority**: Low
- **Effort**: Low
- **Evidence**: Read, plus git history and grep in this repository. Other repositories were not searched.

### Email logger depends on the console framework

- **Class**: Actionable (not fixed, report-only run)
- **Persona**: 1
- **What**: Email throws Symfony\Component\Console\Exception\RuntimeException (Dependency Rule).
- **Where**: src/Logger/Email.php:9, 60-90, 124
- **Why**: Library users get console exceptions from a logger that has nothing to do with the console.
- **How**: Throw \InvalidArgumentException for bad settings and \RuntimeException for send failures. The commands already catch \Throwable.
- **Priority**: Low
- **Effort**: Low
- **Evidence**: Read only.

## Accepted

- Two flatteners without a shared base class: the shared part is small and a hierarchy is not justified.

## Skill checklist

| Item | Verdict | Evidence |
| --- | --- | --- |
| Dependencies point inward | fail | Email.php:9, CloudflareApi trait |
| SRP | fail | ChannelLogger, ZoneFlattener::listRecords |
| OCP | pass | New channels are added as classes, without editing the command |
| LSP | fail | Email level methods |
| ISP | fail | Buffer API on flatteners |
| DIP | fail | Concrete clients built in the trait |
| Patterns have a reason | pass | MultiOutput fans out to console and mail |
| Tests cover the code | fail | Filed in the clean-code row |

## Per-persona summary

| # | Persona | Result |
| --- | --- | --- |
| 1 | Structure & Naming Architect | Console exception in the logger |
| 2 | Fresh Eyes & Clarity | Dead buffer API |
| 3 | Consistency & Long-Term Maintenance | Same root, trait does two jobs |
| 4 | Contracts & Compatibility | Email substitution, public adapter |
| 5 | Security & Resilience | Public authenticated client |
| 6 | Data Integrity Guardian | Nothing new, one write owner verified |
| 7 | Scale & Performance | Gateway code in the use case |
| 8 | Ops/SRE | Client cannot be swapped |
| 9 | Developer Experience Advocate | Nothing new, no pattern misuse |
| 10 | Testing Expert | Confirms the missing seam |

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

- Only this repository was searched for callers of public methods.
