# Debt: architecture on src/

> Created: 2026-12-28 08:59 (local)
> Status: Debt
> Source: /mw-review:personas architecture of src/

## Requirement

### Zone ordering relies on public DNS already showing the previous write

- **What**: The order option exists for zones that include each other. The second zone resolves its include through public DNS moments after the first was written, so it can read the old value.
- **Where**: src/AccountFlattener.php:72-95; lookups start at src/ZoneFlattener.php:131
- **Why**: The second zone can stay one run behind, which delays adding or removing a sender. The README says this was never tested. It is debt because the resolver lives in the midweste/spf-lib-flattener package.
- **How**: 1. Let the flattener package accept a resolver, which spf-lib already supports in its Decoder. 2. Pass one that answers for names written in this run from memory. 3. Until then, state in the README that dependent zones may need a second run.
- **Priority**: Low
- **Effort**: High

