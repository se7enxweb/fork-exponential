# Contributing to fork-exponential

Thank you for helping. Issues and pull requests are welcome at
<https://github.com/se7enxweb/fork-exponential>.

## Development

```bash
composer update
vendor/bin/phpunit              # tests; the HTTP layer is faked, nothing talks to GitHub
php tools/render-docs.php       # regenerate docs/official-repositories.md (composer docs)
phpstan analyse                 # static analysis
php-cs-fixer fix                # coding standard (PSR-12)
```

CI runs all of the above on PHP 8.0 to 8.5 for every pull request.

Rules:

- Tests never create real forks or call the real GitHub API. Use `tests/Support/FakeHttpClient.php`.
- The tool never prints, logs or stores a token. A test checks this; keep it passing.
- Keep the runtime free of Composer dependencies (the PHAR ships without a `vendor/` directory).
- Code runs on PHP 8.0: no enums, readonly properties or other 8.1+ syntax.

## The repository list

`data/official-repos.json` is the source of truth. Only public, non-archived repositories of the
`se7enxweb` account belong there. After changing it, run `composer docs` and commit both files.

## Commit messages

Start the title with one of `Added:`, `Updated:`, `Removed:` or `Renamed:`, followed by a short sentence,
and explain what and why in the body. Add a line to the `CHANGELOG.md` section of the next version.

## Releases

Tags are permanent. The next version is chosen from the existing tags
(`git tag -l 'v*' --sort=version:refname`); the last position keeps counting (`0.1.9` is followed by
`0.1.10`). `Application::VERSION` and `CHANGELOG.md` are updated in a commit before the tag; the release
workflow checks both and attaches the PHAR when it creates the release.
