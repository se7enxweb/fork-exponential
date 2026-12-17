# Installation

Requirements: PHP 8.0 to 8.6 with the `curl` and `json` extensions. No other runtime dependency.

## Composer (global)

```bash
composer global require se7enxweb/fork-exponential
fork-exponential --version
```

Make sure Composer's global `vendor/bin` directory is on your `PATH` (`composer global config bin-dir --absolute`).

## PHAR

Every [GitHub release](https://github.com/se7enxweb/fork-exponential/releases) carries a single-file PHAR
and its SHA-256 checksum:

```bash
curl -LO https://github.com/se7enxweb/fork-exponential/releases/latest/download/fork-exponential.phar
curl -LO https://github.com/se7enxweb/fork-exponential/releases/latest/download/fork-exponential.phar.sha256
sha256sum -c fork-exponential.phar.sha256
php fork-exponential.phar --version
```

## From a clone

```bash
git clone https://github.com/se7enxweb/fork-exponential.git
fork-exponential/bin/fork-exponential --version
```

No `composer install` is needed to run it; the bundled autoloader is used when there is no `vendor/`.

## Check the setup

```bash
fork-exponential doctor
```

`doctor` checks PHP, curl, the token (kind, account, scopes) and the remaining rate limit.
