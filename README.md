# Cloudflare SPF (Sender Policy Framework) Flattening/Splitting Library

# Use at your own risk!

Run the tests with `composer test`. They use an in-memory stand-in for the Cloudflare API.

Extension of the wonderful? SPF-LIB-FLATTENER by me (https://github.com/thecleanbedroom/spf-lib-flattener) and SPF-LIB library by mlocati (https://github.com/mlocati/spf-lib)

This PHP library allows you to:

- retrieve the v=spfmaster spf record from Cloudflare
- flatten a spf record into ips addresses
- split a flattened spf record into primary and child spf records
- update the root spf record (v=spf a mx include:spf1.domain.com include:spf2.domain.com -all)
- create and update spf sub records (spf1.domain.com spf2.domain.com)

## Short introduction about Cloudflare SPF Flattener/Splitter

This library is meant to address the issue where more than 10 lookups are present in a SPF record. It will retrieve a source spf txt record that starts with v=spfmaster, flatten, and split that into 2048 character subdomain spf records with resolved ip addresses. Then it will update your primary record, and create any secondary records.

## Installation

You can install this library with Composer:

```sh
composer require midweste/cloudflare-spf-flattener
```

## Code Usage

### Flattening all account zones

```php
use CloudflareSpf\AccountFlattener;

require __DIR__ . '/../vendor/autoload.php';

$apiToken = 'XXXXXXXXXXXXXXXXXXXXXXXXXXXXXXX';
$account = new AccountFlattener($apiToken);
$account->addExcluded('excluded-domain.com')->addOrder('primary-domain.com')->flatten();

```

### Flattening an account zone

```php
use CloudflareSpf\ZoneFlattener;

require __DIR__ . '/../vendor/autoload.php';

$apiToken = 'XXXXXXXXXXXXXXXXXXXXXXXXXXXXXXX';
$zone = new ZoneFlattener('example.com', $apiToken);
$zone->flatten();

```

## Cli Usage

### Configuration

Copy the settings.json.example and fill in the stubs

- Most settings pretty self explanatory
- Every excluded zone must exist in the account. An unknown name stops the run before anything is changed, so a typo cannot expose the zone it was meant to protect.
- Ordering is there if you need to set a specific order (one domain uses include of another). The second domain reads the first one through public DNS, which can still show the old value, so it may need a second run.
- Email log_level is the minimum level you want notification for, generally error is fine. Change to "debug" to be notified every time.
- SSL is one of: none, tls, ssl (uses phpmailer). "none" sends the mail and the password unencrypted.
- Set notifications enabled to false to send no mail. Both commands use the notification settings.

```json
{
  "api_token": "xxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxx",
  "zones": {
    "excluded": ["excluded-one.com", "excluded-two.com"],
    "order": ["first-domain.com", "second-domain.com"]
  },
  "notifications": {
    "enabled": true,
    "channels": ["email"],
    "settings": {
      "email": {
        "log_level": "error",
        "host": "smtp.mailserver.org",
        "username": "smtp@username.com",
        "password": "xxxxxxxxxxxxxxxxx",
        "port": 587,
        "ssl": "tls",
        "from_email": "from@domain.com",
        "to_email": "to@domain.com"
      }
    }
  }
}
```

### Flattening all account zones

```bash
php bin/cloudflare-spf-flattener account:flatten /path/to/settings.json
```

### Flattening an account zone

```bash
php bin/cloudflare-spf-flattener zone:flatten /path/to/settings.json example.com
```

### Showing the changes without making them

Both commands accept `--dry-run`:

```bash
php bin/cloudflare-spf-flattener zone:flatten /path/to/settings.json example.com --dry-run
```

In code, call `setDryRun(true)` before `flatten()`.

### Trying again after a failure

Both commands accept `--retry`: a run that fails is repeated once after 5 minutes, so a short network or DNS outage sends no error mail. Meant for cron jobs:

```bash
php bin/cloudflare-spf-flattener account:flatten /path/to/settings.json --retry
```

### Output of CLI

```
NOTICE: Start account spf flattening
NOTICE: Started splitting SPF records for first-domain.com
NOTICE: Creating spf1.first-domain.com with [v=spf1 ip4:1.2.3.4]
NOTICE: Updating first-domain.com from [v=spf1 mx -all] to [v=spf1 mx include:spf1.first-domain.com -all]
NOTICE: Finished splitting SPF records for first-domain.com
NOTICE: Started splitting SPF records for second-domain.com
NOTICE: No Stub SPF record found using v=spfmaster for domain second-domain.com
INFO: Excluded excluded-one.com.  Skipping
NOTICE: Finished account spf flattening
```

All changes of a zone are sent in one request, so either all of them are made or none. A zone that fails is reported and the other zones still run, but the command ends with an error.

## Development

```bash
composer lint      # code style, PSR-12; vendor/bin/phpcbf fixes most findings
composer analyse   # static analysis
composer test
```

GitHub runs the same checks on every pull request and every push to `main`.

## Do you want to really say thank you?

You can offer the original author of Spf-Lib that did all the heavy lifting (mlocati) a [monthly coffee](https://github.com/sponsors/mlocati) or a [one-time coffee](https://paypal.me/mlocati) :wink:
