# Debt: uncle-bob-craft on src/

> Created: 2026-12-28 08:57 (local)
> Status: Debt (log buffer finding fixed 2026-12-28 in `149c8d0`; getApiAdapter() is open)
> Source: /mw-review:personas uncle-bob-craft of src/

## Requirement

### Flatteners expose a log buffer API that never works

- **What**: ChannelLogger mixes forwarding to a logger with buffering and level filtering. Flatteners get logEntries(), logEntriesFiltered(), setLogLevel(), logLevel() and logLevels(), but only Email fills the buffer (ISP, SRP).
- **Where**: src/Traits/ChannelLogger.php:12-87; src/ZoneFlattener.php:14; src/AccountFlattener.php:12
- **Why**: Callers can set a level that has no effect and read an always empty log. It is debt because the methods are public.
- **How**: 1. Split the trait into a forwarding part for flatteners and a buffering part for Email. 2. Remove the buffer methods from the flatteners. 3. List the removal in the release notes.
- **Priority**: Low
- **Effort**: Low

### Public getApiAdapter() hands out an authenticated client

- **What**: getApiAdapter() is public on both flatteners. Commit d1d2d0f changed it from protected. The only callers are inside src.
- **Where**: src/Traits/CloudflareApi.php:16-19
- **Why**: Any holder of a flattener can make arbitrary calls with the token. It also ties the public API to an SDK class. It is debt because narrowing visibility breaks outside callers, if any.
- **How**: 1. Check dependent projects for calls. 2. Make the method protected. 3. Note it in the release notes.
- **Priority**: Low
- **Effort**: Low

