# Personas run: code-refactoring-tech-debt on src/

> Created: 2026-12-28 09:00 (local)
> Status: Done
> Findings: ../2026-12-28T0900--personas-src-code-refactoring-tech-debt-review.md

Actionable: 2. Debt: 4. Changes: 0 (default mode, nothing fixed).

## Findings

### Locked dependencies have 27 published security advisories

- **Class**: Actionable (not fixed, report-only run)
- **Persona**: 5
- **What**: composer audit reports 15 for guzzlehttp/guzzle (2 high), 5 for guzzlehttp/psr7 and 7 for phpmailer/phpmailer.
- **Where**: composer.lock; composer.json (phpmailer ^6.0); used in src/Traits/CloudflareApi.php and src/Logger/Email.php
- **Why**: These packages carry the API token and SMTP password. The two high ones concern CLI application servers and host checks, so the direct risk for this one-shot command with a fixed host looks limited. That is a judgment from the titles.
- **How**: Update guzzle to 7.19.1 or later and psr7 to 2.13.4 or later within the current constraints. Change phpmailer to ^7.4, then recheck Email::send(). Run composer audit again.
- **Priority**: High
- **Effort**: Low
- **Evidence**: composer audit --locked run on 2026-12-28; the installed guzzle, psr7 and flattener match the lock file. No exploit path was tested.

### Dependencies float on development branches

- **Class**: Debt (not fixed, report-only run)
- **Persona**: 3, 6
- **What**: minimum-stability is dev without prefer-stable, and midweste/spf-lib-flattener is required as dev-main. Many locked packages are development builds.
- **Where**: composer.json (require, minimum-stability); composer.lock; affects src/ZoneFlattener.php:131-133
- **Why**: An ordinary composer update can pull in untested code that decides what is written to live DNS. It is debt because it needs a release process for the flattener package.
- **How**: 1. Tag a release of midweste/spf-lib-flattener. 2. Require it with a caret range. 3. Set minimum-stability to stable, or add prefer-stable: true. 4. Update the lock file and compare the flattened output for known zones before use.
- **Priority**: High
- **Effort**: Low
- **Evidence**: Read from composer.json and composer.lock. git ls-remote listed no tags for the flattener repository.

### PHP 7.2.5 floor is unsupported and holds the code back

- **Class**: Debt (not fixed, report-only run)
- **Persona**: 2
- **What**: composer.json allows PHP 7.2.5, and Lando uses 7.2. The oldest branch php.net still lists is 8.2, whose support ends on 2026-12-31.
- **Where**: composer.json; .lando.yml; untyped properties across src/
- **Why**: Typed properties, enums and the PHP 8.1 only SDK 2.0 are out of reach. It is debt because raising the floor breaks users on older PHP.
- **How**: 1. Check which PHP version production runs. 2. Raise the constraint to a supported version, 8.3 or later. 3. Update Lando. 4. Add property types. 5. Release as a new minor version while below 1.0, and note the change. Decide whether the 7.x branch stays.
- **Priority**: Medium
- **Effort**: Medium
- **Evidence**: Constraints read; supported versions from php.net. The PHP version used in production is not visible from the repository.

### No automated checks on changes

- **Class**: Debt (not fixed, report-only run)
- **Persona**: 8
- **What**: There is no CI, static analysis, code style tool or dependency audit, and composer.json has no scripts.
- **Where**: composer.json; repository root
- **Why**: The advisories and several findings of this sweep could have been reported automatically. It is debt because the infrastructure is missing.
- **How**: 1. Add PHPStan at a low level with a baseline. 2. Add composer scripts for lint, analysis and audit, and for tests once they exist. 3. Run them in a GitHub Actions workflow on push and pull request.
- **Priority**: Medium
- **Effort**: Low
- **Evidence**: git ls-files shows no such config.

### The SDK is used for four calls and already bypassed for one

- **Class**: Debt (not fixed, report-only run)
- **Persona**: 4
- **What**: Only listZones, addRecord, updateRecordDetails and the HTTP adapter are used. listRecords() was rewritten locally because the SDK version uses deprecated parameters.
- **Where**: src/Traits/CloudflareApi.php; src/ZoneFlattener.php:50-78, 184, 199
- **Why**: Missing timeouts, comments on create and paging all come from SDK limits. It is debt because the public getApiAdapter() exposes an SDK type.
- **How**: 1. Put all calls in one small client class (see the finding on clients in the uncle-bob-craft report). 2. Then choose between keeping the SDK adapter and using Guzzle directly. 3. Do not expect an upgrade to help: DNS.php and Zones.php behave the same in 2.0.0.
- **Priority**: Low
- **Effort**: Medium
- **Evidence**: SDK 2.0.0 source files were compared with the pinned 1.4.0: DNS.php is identical, and Zones.php differs only in nullable types of one unrelated method.

### Package metadata is incomplete

- **Class**: Actionable (not fixed, report-only run)
- **Persona**: 1, 9
- **What**: composer.json has a fixed version 0.1.0 but the repository has no tags, and the command is not declared under `bin`.
- **Where**: composer.json; bin/cloudflare-spf-flattener:1-2
- **Why**: Projects that install the package get no vendor/bin command, and the version never changes. The shebang is on line 2 after the PHP tag, so the file cannot run directly.
- **How**: Move the shebang to line 1, add `"bin": ["bin/cloudflare-spf-flattener"]`, remove the version field and use git tags. The bin file also needs to find the autoloader when installed as a dependency.
- **Priority**: Low
- **Effort**: Low
- **Evidence**: Read, plus git tag, which lists none.

## Accepted

- The main and 7.x branches have identical src and composer.json today, so keeping both causes no drift yet.

## Skill checklist

| Item | Verdict | Evidence |
| --- | --- | --- |
| Duplicated code | covered | Filed in the clean-code row |
| Complex code | pass | Highest complexity 11 (Email::setSettings), no method over 50 lines |
| Technology debt | fail | PHP floor, development branches, advisories |
| Testing debt | covered | Filed in the clean-code row |
| Documentation debt | covered | Filed in the architecture row |
| Infrastructure debt | fail | No checks, no release tags |
| Impact in hours or money | n/a | No data exists, so no figures are given |
| Prioritized plan | pass | See suggested order |
| Prevention gates | pass | See the finding on automated checks |

## Per-persona summary

| # | Persona | Result |
| --- | --- | --- |
| 1 | Structure & Naming Architect | Package metadata |
| 2 | Fresh Eyes & Clarity | PHP floor |
| 3 | Consistency & Long-Term Maintenance | Development branches allowed |
| 4 | Contracts & Compatibility | Thin SDK use |
| 5 | Security & Resilience | 27 advisories |
| 6 | Data Integrity Guardian | dev-main decides DNS content |
| 7 | Scale & Performance | One hotspot, already covered |
| 8 | Ops/SRE | No automated checks |
| 9 | Developer Experience Advocate | Missing bin entry |
| 10 | Testing Expert | Order of work only |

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

- Advisories were judged by title and version range only.

## Suggested order for the findings of this sweep

1. Protect live DNS: sub-record filter, fail-closed exclusions, stub without IPs, logging of old values. Add tests for each fix as it is made.
2. Make runs complete: zone paging, failure isolation per zone, all changes in one step.
3. Correct the include handling in midweste/spf-lib-flattener, tag it, and pin it.
4. Update the packages with advisories.
5. Notifications: explicit flush, enabled flag, severity in the subject, fewer routine warnings.
6. Cleanup: one API client class, one formatter, dead code, types.
