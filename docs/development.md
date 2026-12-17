# Development

## Layout

| Path | Contents |
|---|---|
| `bin/fork-exponential` | Entry point (Composer autoloader if present, else `src/autoload.php`) |
| `src/Application.php` | Option parsing, wiring (by hand, no container), error handling |
| `src/Command/` | One class per command; `RepositoryCommand` holds the select, resolve, prepare, process, report flow |
| `src/Forge/` | `Forge` interface, `GitHubForge`, `MirrorForge`, `GitLabForge`, `GiteaForge`, `ForgeClient` |
| `src/Git/` | The git engine: `PairSync`, branch classification, credentials, the git runner |
| `src/Service/` | GitHub fork, sync and status services, target resolution |
| `src/GitHub/` | `GitHubApi`, `RetryPolicy`, `RateLimit`, token handling |
| `src/Http/` | `HttpClient` and `ConcurrentHttpClient` (curl, curl_multi), ETag caches, logging decorator |
| `src/Catalog/` | The repository list, its validator |
| `src/Console/` | Input, output, colors, prompt, reporter, logger, redactor |
| `src/Model/` | Value objects: `Target`, `Selection`, `Result`, `Outcome` |
| `data/` | `official-repos.json` and its schema |
| `tools/` | `render-docs.php`, `build-phar.php` |

## Checks

```bash
composer update
vendor/bin/phpunit
php tools/render-docs.php --check
phpstan analyse            # level 8
php-cs-fixer fix --dry-run --diff
```

CI runs them on PHP 8.0 to 8.6. Tests never talk to a real forge: `tests/Support/FakeHttpClient.php`
answers from canned responses and records every request.

## Releases

Tags are permanent and never moved. The next version is chosen from the existing tags
(`git tag -l 'v*' --sort=version:refname`, `gh release list`); the last position keeps counting.
`Application::VERSION` and the `CHANGELOG.md` section are updated in a commit before the tag. The release
workflow runs the tests, checks that the tag matches `Application::VERSION`, builds the PHAR and creates
the release with the PHAR and its checksum in one step.
