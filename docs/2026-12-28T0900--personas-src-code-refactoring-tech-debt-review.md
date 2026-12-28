# Debt: code-refactoring-tech-debt on src/

> Created: 2026-12-28 09:00 (local)
> Status: Debt
> Source: /mw-review:personas code-refactoring-tech-debt of src/

## Requirement

### Dependencies float on development branches

- **What**: minimum-stability is dev without prefer-stable, and midweste/spf-lib-flattener is required as dev-main. Many locked packages are development builds.
- **Where**: composer.json (require, minimum-stability); composer.lock; affects src/ZoneFlattener.php:131-133
- **Why**: An ordinary composer update can pull in untested code that decides what is written to live DNS. It is debt because it needs a release process for the flattener package.
- **How**: 1. Tag a release of midweste/spf-lib-flattener. 2. Require it with a caret range. 3. Set minimum-stability to stable, or add prefer-stable: true. 4. Update the lock file and compare the flattened output for known zones before use.
- **Priority**: High
- **Effort**: Low

### PHP 7.2.5 floor is unsupported and holds the code back

- **What**: composer.json allows PHP 7.2.5, and Lando uses 7.2. The oldest branch php.net still lists is 8.2, whose support ends on 2026-12-31.
- **Where**: composer.json; .lando.yml; untyped properties across src/
- **Why**: Typed properties, enums and the PHP 8.1 only SDK 2.0 are out of reach. It is debt because raising the floor breaks users on older PHP.
- **How**: 1. Check which PHP version production runs. 2. Raise the constraint to a supported version, 8.3 or later. 3. Update Lando. 4. Add property types. 5. Release as a new minor version while below 1.0, and note the change. Decide whether the 7.x branch stays.
- **Priority**: Medium
- **Effort**: Medium

### No automated checks on changes

- **What**: There is no CI, static analysis, code style tool or dependency audit, and composer.json has no scripts.
- **Where**: composer.json; repository root
- **Why**: The advisories and several findings of this sweep could have been reported automatically. It is debt because the infrastructure is missing.
- **How**: 1. Add PHPStan at a low level with a baseline. 2. Add composer scripts for lint, analysis and audit, and for tests once they exist. 3. Run them in a GitHub Actions workflow on push and pull request.
- **Priority**: Medium
- **Effort**: Low

### The SDK is used for four calls and already bypassed for one

- **What**: Only listZones, addRecord, updateRecordDetails and the HTTP adapter are used. listRecords() was rewritten locally because the SDK version uses deprecated parameters.
- **Where**: src/Traits/CloudflareApi.php; src/ZoneFlattener.php:50-78, 184, 199
- **Why**: Missing timeouts, comments on create and paging all come from SDK limits. It is debt because the public getApiAdapter() exposes an SDK type.
- **How**: 1. Put all calls in one small client class (see the finding on clients in the uncle-bob-craft report). 2. Then choose between keeping the SDK adapter and using Guzzle directly. 3. Do not expect an upgrade to help: DNS.php and Zones.php behave the same in 2.0.0.
- **Priority**: Low
- **Effort**: Medium

