# Personas run: clean-code on src/

> Created: 2026-12-28 08:55 (local)
> Status: Done
> Findings: ../2026-12-28T0855--personas-src-clean-code-review.md

Actionable: 8. Debt: 1. Changes: 0 (default mode, nothing fixed).

## Findings

### Unknown zone raises a PHP conversion error instead of the intended message

- **Class**: Actionable (not fixed, report-only run)
- **Persona**: 1, 2
- **What**: getApiZoneId() overwrites its `$zone` string with the API response object, then concatenates that object into the error message.
- **Where**: src/Traits/CloudflareApi.php:28-30
- **Why**: A mistyped domain or a token without access to the zone reports 'Object of class stdClass could not be converted to string'. The written message never appears.
- **How**: Name the response `$response`, test `$response->result`, and keep `$zone` for the message.
- **Priority**: Medium
- **Effort**: Low
- **Evidence**: Run offline: Error 'Object of class stdClass could not be converted to string'.

### AccountFlattener::flatten() always returns an empty array

- **Class**: Actionable (not fixed, report-only run)
- **Persona**: 4, 7
- **What**: `$flattened` is initialised and returned but never filled. The result of each ZoneFlattener::flatten() is dropped.
- **Where**: src/AccountFlattener.php:70, 94, 97
- **Why**: A caller cannot tell a run that wrote records from one that did nothing. The return type promises results.
- **How**: Set `$flattened[$zoneName] = $flattener->setLogger($this->logger())->flatten();`.
- **Priority**: Medium
- **Effort**: Low
- **Evidence**: Run offline: return value [] after 2 record writes.

### addUpdateRecord logs success before checking the result and mixes two error styles

- **Class**: Actionable (not fixed, report-only run)
- **Persona**: 4, 5, 6, 8
- **What**: The create path logs 'New record created' before anyone reads the bool. Create failure returns false, update failure throws. The update error text repeats its own prefix. One method does create, compare, update and error parsing.
- **Where**: src/ZoneFlattener.php:176-213, 158-160, 167-169
- **Why**: After a failed create the log says the record exists. Callers must handle both false and exceptions.
- **How**: Split into createRecord() and updateRecord(), each throwing on failure and returning void. Log after success. Remove the first `$errors` entry. Then drop the `=== false` checks in flatten().
- **Priority**: Medium
- **Effort**: Low
- **Evidence**: Run offline: 'New record created for spf1.a.com' logged for a rejected create; update error read 'Problem updating record for spf1.a.com: Problem updating record for spf1.a.com, boom'.

### Log line format is defined twice and one copy calls var_dump

- **Class**: Actionable (not fixed, report-only run)
- **Persona**: 3
- **What**: ChannelLogger::logFormatMessage() and MultiOutput::format() hold the same '%s: %s %s' rule. The first uses var_dump($context, true), which prints to stdout and returns nothing.
- **Where**: src/Traits/ChannelLogger.php:77-87, src/Logger/MultiOutput.php:30-43
- **Why**: Context passed to a logger is lost from the email body and leaks to stdout. No current src call passes context, so it affects library callers and future code.
- **How**: Keep one formatter (the json_encode version) and use it from both loggers.
- **Priority**: Medium
- **Effort**: Low
- **Evidence**: Run offline: returned 'INFO: msg ', with the array dumped to stdout.

### Settings file is read and parsed again by every getter

- **Class**: Actionable (not fixed, report-only run)
- **Persona**: 2
- **What**: Each of the five getters calls getSettings(), which reads and decodes the file.
- **Where**: src/Command/AbstractCommand.php:15-79
- **Why**: One run can see different versions of the file if it is edited meanwhile, and four getters repeat the same isset and is_array rule.
- **How**: Load the settings once in execute() and pass the array to the getters. Add one helper that returns a nested array or [].
- **Priority**: Low
- **Effort**: Low
- **Evidence**: Read only.

### Commands duplicate the argument definition and the failure handler

- **Class**: Actionable (not fixed, report-only run)
- **Persona**: 9
- **What**: Both commands repeat the settings-json argument, the MultiOutput setup and the same catch block.
- **Where**: src/Command/AccountFlatten.php:24, 30, 56-59; src/Command/ZoneFlatten.php:24, 31, 41-44
- **Why**: A change to failure reporting must be made twice.
- **How**: Move the argument and the try/catch to AbstractCommand and let each command implement one method for its own work.
- **Priority**: Low
- **Effort**: Low
- **Evidence**: Read only.

### Dead code and misleading names

- **Class**: Actionable (not fixed, report-only run)
- **Persona**: 1, 9
- **What**: Unused `$logger` property, redundant `$apiToken = false`, unreachable `return false`, returned value from a destructor, a commented-out property, a same-namespace import, and `$user` holding an HTTP response.
- **Where**: src/Command/AbstractCommand.php:13, 17; src/Logger/Email.php:46, 126; src/Traits/ChannelLogger.php:15; src/Command/AccountFlatten.php:9; src/Command/ZoneFlatten.php:7; src/ZoneFlattener.php:74
- **Why**: Readers look for a purpose that is not there.
- **How**: Delete the dead lines. Rename `$user` to `$response`.
- **Priority**: Low
- **Effort**: Low
- **Evidence**: Read, plus grep for uses in src and bin.

### TTL, record comment and page size are inline literals

- **Class**: Actionable (not fixed, report-only run)
- **Persona**: 6
- **What**: TTL 60, page size 5000000 (twice) and the 'DO NOT EDIT' comment sit inside methods. The comment hard-codes v=spfmaster although the stub prefix is a parameter.
- **Where**: src/ZoneFlattener.php:42, 93, 179, 197; prefix default at 116 and 138
- **Why**: With a custom prefix the comment names the wrong stub record. The defaults of flatten() and splitSpfStub() can drift.
- **How**: Use named class constants and build the comment from the prefix. Drop the defaults on the protected splitSpfStub().
- **Priority**: Low
- **Effort**: Low
- **Evidence**: Read only.

### No automated tests cover code that writes production DNS

- **Class**: Debt (not fixed, report-only run)
- **Persona**: 10
- **What**: The repository has no tests and no test tool.
- **Where**: composer.json, src/
- **Why**: Coverage is zero on code that changes live mail authentication. It is debt because the test infrastructure does not exist.
- **How**: 1. Add PHPUnit as a dev dependency with a phpunit.xml and tests/. 2. Start with txtRemoveQuotes and settings validation. 3. Add a fake HTTP adapter and cover create, no change, update, missing stub and API failure in ZoneFlattener. 4. Cover ordering and exclusion in AccountFlattener.
- **Priority**: High
- **Effort**: Medium
- **Evidence**: git ls-files shows no tests; the README says 'No tests yet'.

## Accepted

- listRecords has seven parameters because it replaces the SDK method of the same shape, and its comment explains why (src/ZoneFlattener.php:50-56).
- PSR-3 method comments in ChannelLogger repeat the standard and do no harm.

## Skill checklist

| Item | Verdict | Evidence |
| --- | --- | --- |
| Functions under 20 lines | fail | addUpdateRecord 24, Email::setSettings 25, ZoneFlattener::flatten 22 code lines |
| One thing per function | fail | addUpdateRecord |
| Names reveal intent | fail | $user, reused $zone |
| Comments avoided or useful | mostly pass | The quoted-string comment is useful; ChannelLogger.php:15 is commented-out code |
| Argument count | fail, accepted | listRecords has 7, copied from the SDK signature |
| Failing test for the change | fail | No tests exist |

## Per-persona summary

| # | Persona | Result |
| --- | --- | --- |
| 1 | Structure & Naming Architect | Variable reuse and names |
| 2 | Fresh Eyes & Clarity | Unknown zone error, repeated settings reads |
| 3 | Consistency & Long-Term Maintenance | Duplicate formatter |
| 4 | Contracts & Compatibility | Empty return value, mixed error styles |
| 5 | Security & Resilience | False success log |
| 6 | Data Integrity Guardian | Inline write policy literals |
| 7 | Scale & Performance | Nothing new |
| 8 | Ops/SRE | Repeated error text |
| 9 | Developer Experience Advocate | Copied command code, dead code |
| 10 | Testing Expert | No tests (debt) |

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

- Behavior was proved against an in-memory API stub, never the real API.
