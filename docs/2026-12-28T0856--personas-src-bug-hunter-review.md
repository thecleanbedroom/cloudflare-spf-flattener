# Debt: bug-hunter on src/

> Created: 2026-12-28 08:56 (local)
> Status: Fixed 2026-12-28 in `149c8d0` and midweste/spf-lib-flattener `61ba321`
> Source: /mw-review:personas bug-hunter of src/

## Requirement

### Included domains that use a or mx produce a wrong SPF record

- **What**: toFlatRecord() uses includes-only mode. The dependency keeps 'a' and 'mx' from an included domain as plain text, so in the result they refer to the zone itself, not to the included domain.
- **Where**: src/ZoneFlattener.php:131-132; cause in vendor/midweste/spf-lib-flattener/src/RecordFlattener.php:113-117, 152-172
- **Why**: Servers of the included sender lose authorization and can fail SPF, while the zone's own A and MX hosts gain it. It is debt because the fix belongs in the midweste/spf-lib-flattener package.
- **How**: 1. In RecordFlattener::flattenInclude(), resolve a, mx and ptr of the included domain to IPs by turning includes-only off for nested records. 2. Use the mechanism's own domain spec instead of the current domain in flattenA() and flattenMx(). 3. Follow a redirect inside an include. 4. Release, update the lock file, and add a test with an include that uses a and mx.
- **Priority**: High
- **Effort**: Medium

### Cloudflare requests have no timeout

- **What**: The SDK builds its Guzzle client without a timeout and offers no option for one. Guzzle waits without limit by default.
- **Where**: src/Traits/CloudflareApi.php:16-19; vendor/cloudflare/sdk/src/Adapter/Guzzle.php:25-29
- **Why**: A stalled connection can hang a cron run and allow runs to pile up. It is debt because the public getApiAdapter() declares the concrete SDK class as its return type.
- **How**: 1. Write an adapter that implements Cloudflare\API\Adapter\Adapter with timeout and connect_timeout set. 2. Change getApiAdapter() to return the Adapter interface. 3. Record the signature change in the release notes.
- **Priority**: Medium
- **Effort**: Medium

