# Debt: clean-code on src/

> Created: 2026-12-28 08:55 (local)
> Status: Fixed 2026-12-28 in `149c8d0`
> Source: /mw-review:personas clean-code of src/

## Requirement

### No automated tests cover code that writes production DNS

- **What**: The repository has no tests and no test tool.
- **Where**: composer.json, src/
- **Why**: Coverage is zero on code that changes live mail authentication. It is debt because the test infrastructure does not exist.
- **How**: 1. Add PHPUnit as a dev dependency with a phpunit.xml and tests/. 2. Start with txtRemoveQuotes and settings validation. 3. Add a fake HTTP adapter and cover create, no change, update, missing stub and API failure in ZoneFlattener. 4. Cover ordering and exclusion in AccountFlattener.
- **Priority**: High
- **Effort**: Medium

