# Changelog

All notable changes to this project are documented here. Versions follow the tags on GitHub; a
published version is never changed.

## [0.5.0] - 2026-12-17

- Added: `doctor` command: PHP, curl, git, token kind, account, scopes and remaining rate limit, never the token.
- Added: `fork` checks the token's scopes before changing anything and stops with exit code 3 when a classic
  token has neither `public_repo` nor `repo`.
- Added: documentation site in `docs/` (installation, usage, authentication, repository list, forges,
  automation, security, troubleshooting, development) and `SECURITY.md`.
- Updated: messages quoting API answers and descriptions in repository lists can no longer carry terminal
  control sequences; log files are created with private permissions; curl verifies certificates explicitly
  and never redirects to a non-HTTPS address.
- Updated: PHPStan level 8.

## [0.4.0] - 2026-12-17

- Added: any direction between GitHub and GitLab (gitlab.com or self-hosted): GitHub -> GitHub (forks),
  GitHub -> GitLab (import with pull mirroring), GitLab -> GitLab (GitLab fork on one host, mirror across
  hosts), GitLab -> GitHub (new repository filled with git push); Gitea and Forgejo as targets (pull
  mirrors). New options `--source-forge`, `--source-url`, `--source-owner`, `--forge`, `--forge-url`.
- Added: a git engine for re-syncing any pair: branches are classified as up to date, fast-forward, copy
  ahead or diverged; only safe moves are pushed, always with `--force-with-lease`; diverged history is never
  overwritten unless `--force-with-lease` is given; `--two-way` pushes a copy that is ahead back to the
  source; every result says what moved. `--engine=auto|api|git`, `--all-branches`.
- Added: GitHub fork sync checks for divergence before merge-upstream and refuses it unless `--merge`; a fork
  that is already current costs no write.
- Added: GitLab tokens from `GITLAB_TOKEN` (target), `GITLAB_SOURCE_TOKEN` (source) or `glab`; Gitea and
  Forgejo tokens from `GITEA_TOKEN` and `FORGEJO_TOKEN`. Every token only goes to its own host, also for git.

## [0.3.0] - 2026-12-16

- Added: concurrent reads for `fork`, `sync` and `status` through `curl_multi` (`--concurrency=<n>`, 1 to 32,
  default 8): every fork is looked up at once, and `status` fetches all comparisons at once. Writes (fork,
  merge-upstream) stay one at a time.
- Added: GitHub answers with an ETag are kept between runs in `$XDG_CACHE_HOME/fork-exponential`
  (or `~/.cache/fork-exponential`, private permissions); the next run asks conditionally and a 304 costs no
  quota. `--no-cache` turns it off.
- Added: `-i`/`--interactive`: pick groups from a menu when nothing is selected, and confirm before `fork` or
  `sync` changes anything (`-y`/`--yes` skips the question).
- Added: progress (`[3/61] se7enxweb/name`) on standard error while a run is going, in terminals only.
- Added: colored PASS/SKIP/DRY/FAIL in terminals; `NO_COLOR` and `TERM=dumb` are respected, `--no-color` and
  `--color` override.
- Added: `completion bash|zsh|fish` prints a shell completion script; `list --names` and `list --groups`
  feed it.

## [0.2.0] - 2026-12-16

- Updated: commands are thin; the work moved into services (`ForkService`, `SyncService`, `StatusService`,
  `TargetResolver`, `ForkInspector`) that return `Result` value objects, printed by one `Reporter`.
- Updated: the HTTP layer retries with exponential backoff and jitter (`RetryPolicy`), honors `Retry-After` on
  secondary rate limits, waits for the reset of an exhausted primary limit (bounded by the new `--max-wait`),
  retries network errors on reads only, and sends conditional requests (ETag) so repeated reads cost no quota.
- Updated: curl asks for compressed responses and HTTP/2, only speaks HTTP(S), and sends a versioned User-Agent.
- Added: `data/official-repos.schema.json` (JSON Schema) and the `validate` command; every list, bundled or
  given with `--data`, is validated on load and errors name the JSON pointer of the bad value.
- Added: `license` (as GitHub detects it) and `upstream` (the repository it was forked from) for every entry,
  and both as columns in `docs/official-repositories.md`.
- Updated: the list carries a format `version` (1).
- Added: exit codes 4 (rate limit used up for longer than `--max-wait`), 5 (GitHub unreachable or failing)
  and 70 (internal error); a run that has to stop still reports the repositories it finished.
- Added: `-q`/`--quiet`, `-v`/`--verbose`, `-vv`/`--debug` and `--log-file=<file>` (JSON lines). Diagnostics go
  to standard error, results to standard output; every message is scrubbed of tokens.
- Added: `--json` also covers errors and `--version`.
- Updated: unknown or misplaced options are rejected, with a suggestion for typos.
- Updated: the token class is now `GitHub\TokenProvider`; exit codes live in `ExitCode`.

## [0.1.0] - 2026-12-16

- Added: `list`, `fork`, `sync` and `status` commands, with `--dry-run` and `--json` on every command.
- Added: the official repository list `data/official-repos.json` (208 public repositories in nine groups) and
  its generated rendering `docs/official-repositories.md`, checked for drift in CI.
- Added: fork into an organization or your own account through the GitHub forks API (`organization`,
  `name`, `default_branch_only`); existing forks are detected and skipped.
- Added: sync through the merge-upstream API and ahead/behind status through the compare API.
- Added: retries on server errors and waits on GitHub rate limits.
- Added: token from `GITHUB_TOKEN`, `GH_TOKEN` or the `gh` CLI; never printed.
- Added: single-file PHAR in every GitHub release.
