# Debt: coverage on src/

> Created: 2026-12-28 12:43 (local)
> Status: Debt
> Source: /mw-review:coverage triage

## Requirement

### Public methods that nothing uses

- **What**: `ZoneFlattener::getDnsRecordsByType()` and `getDnsTxtRecords()`, `AccountFlattener::getExcluded()` and `getOrder()`, `MultiOutput::addOutput()` and the `$loggers` argument of its constructor have no caller in this repository and are not in the README.
- **Where**: src/ZoneFlattener.php, src/AccountFlattener.php, src/Logger/MultiOutput.php
- **Why**: Unused code has to be read and kept working. It is debt because removing public methods can break code outside this repository.
- **How**: Delete them in the next release that already breaks compatibility, and name them in its release notes.
- **Priority**: Low
- **Effort**: Low
