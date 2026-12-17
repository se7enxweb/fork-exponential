# fork-exponential

Fork the official [Exponential](https://github.com/se7enxweb/exponential) repositories into your own
GitHub organization or user account, keep those forks in sync with upstream, and see how far each fork
has moved.

Exponential is spread over many repositories: the kernel, its kernel libraries, extensions, themes,
clients, apps, documentation and infrastructure. `fork-exponential` knows the official list
([`data/official-repos.json`](data/official-repos.json), rendered as
[`docs/official-repositories.md`](docs/official-repositories.md)) so you can fork exactly the part you
need in one command, and keep it current later with another.

## Install

Needs PHP 8.0 to 8.5 with the `curl` and `json` extensions.

```bash
# Composer, global
composer global require se7enxweb/fork-exponential
fork-exponential --version

# Single PHAR from the GitHub release
curl -LO https://github.com/se7enxweb/fork-exponential/releases/latest/download/fork-exponential.phar
php fork-exponential.phar --version

# From a clone (no `composer install` needed to run it)
git clone https://github.com/se7enxweb/fork-exponential.git
fork-exponential/bin/fork-exponential --version
```

The tool has no runtime dependencies besides PHP's own `curl` extension. It makes a handful of JSON calls
to one API, so a full HTTP library would only add weight to the PHAR and possible version conflicts to a
global Composer install.

## Quick start

```bash
export GITHUB_TOKEN=...            # or GH_TOKEN, or just be signed in with `gh auth login`

fork-exponential list                              # every official repository, by group
fork-exponential list --group=kernel --required    # what a working install needs from the kernel group
fork-exponential fork --required --target=my-org --dry-run   # see the plan
fork-exponential fork --required --target=my-org             # do it
fork-exponential status --required --target=my-org           # ahead/behind upstream
fork-exponential sync --required --target=my-org             # merge upstream into each fork's default branch
```

## Commands

| Command | What it does |
|---|---|
| `list` | Lists the official repositories. `--group=<groups>`, `--required`, `--json`. |
| `fork` | Forks the selected repositories into `--target`. Skips forks that already exist. |
| `sync` | Syncs each fork's default branch with upstream (GitHub's merge-upstream). |
| `status` | Shows how many commits each fork is ahead of and behind upstream. |
| `validate` | Checks the repository list (or `--data=<file>`) against the schema. |
| `completion <shell>` | Prints a completion script for `bash`, `zsh` or `fish`. |
| `help [command]` | Usage. |

**Selecting repositories** (`fork`, `sync`, `status`): name them (`fork-exponential fork ezfind expui ...`), or use
`--group=kernel,extensions`, `--required` (only repositories a working install needs; combines with
`--group`), or `--all`. `--exclude=a,b` drops names from the selection. Nothing is selected by default:
forking everything has to be asked for with `--all`.

**Options:**

- `--target=<login>`: the organization or user account that receives the forks. A user target must be
  your own account; GitHub does not let you fork into another user's account.
- `--prefix=<p>`, `--suffix=<s>`: name the forks `<p><name><s>` instead of `<name>`.
- `--default-branch-only` (`fork`): copy only the default branch.
- `--dry-run`: read what exists and print the plan, change nothing. Works without a token (then it cannot
  check which forks already exist).
- `--json`: one JSON document on standard output, for scripts.
- `--data=<file>`: use another repository list in the same format.
- `--max-wait=<seconds>`: the longest the tool waits for a GitHub rate limit to reset (default 300). A longer
  wait fails the run instead of hanging.

**Rate limits and retries.** Server errors (5xx) and HTTP 429 are retried three times with exponential
backoff and jitter; a `Retry-After` header (GitHub's secondary rate limit) is honored; when the primary
limit is used up the tool waits for the reset, up to `--max-wait`. Network errors are retried for reads
only: a fork request that may have reached GitHub is never sent twice. Reads are conditional (ETag), and
GitHub does not count a `304 Not Modified` answer against the rate limit.

**Interactive use.** `-i`/`--interactive` shows a menu of groups when you did not select anything, and
asks before `fork` or `sync` changes anything (`-y`/`--yes` skips that question, for example in a script
that still wants the menu). In a terminal, results are colored and a progress line shows which repository
is being worked on; `NO_COLOR=1` (see [no-color.org](https://no-color.org)), `TERM=dumb` or `--no-color`
turn colors off, `--color` forces them.

**Shell completion.**

```bash
eval "$(fork-exponential completion bash)"                         # ~/.bashrc
eval "$(fork-exponential completion zsh)"                          # ~/.zshrc
fork-exponential completion fish > ~/.config/fish/completions/fork-exponential.fish
```

**Speed.** Reads run concurrently: `fork`, `sync` and `status` look up every fork at once, and `status`
fetches all comparisons at once (`--concurrency=<n>`, 1 to 32, default 8). Writes (creating a fork,
merging upstream) always run one at a time, as GitHub asks of API clients. Answers that carry an ETag
are kept in `$XDG_CACHE_HOME/fork-exponential` (or `~/.cache/fork-exponential`, readable only by you);
they are never used without asking GitHub first, so they cannot go stale, but an unchanged answer
(`304`) does not count against the rate limit. Only the URL, the ETag, the content type and the public
response body are stored, never a token. `--no-cache` turns the cache off.

**Output and exit codes.** Every repository gets one line: `PASS`, `SKIP` (already forked, or no fork to
sync), `DRY` (dry run) or `FAIL`, followed by a `PASS:`/`FAIL:` summary line.

| Exit code | Meaning |
|---|---|
| 0 | Everything succeeded (or was skipped). |
| 1 | At least one repository failed; the others were processed. |
| 2 | Usage error: unknown command or option, group, repository name, or an invalid repository list. |
| 3 | No token, or GitHub refused it. |
| 4 | The rate limit is used up for longer than `--max-wait`. The run stops and reports what it did. |
| 5 | GitHub could not be reached, or kept failing after the retries. |
| 70 | Internal error: please report it. |

With `--json`, standard output carries exactly one JSON document, errors included
(`{"ok": false, "error": {"type": "usage", "message": "...", "exit_code": 2}}`).

**Diagnostics.** Messages go to standard error and never mix with the results: `-q` shows errors only,
the default adds warnings, `-v` adds progress and the remaining rate limit, `-vv` every HTTP request
(method, URL, status, time). `--log-file=<file>` appends every message as a JSON line. Headers and bodies
are never logged, and every message is scrubbed of anything that looks like a token.

## Examples

```bash
# Fork the kernel group and the extensions, but not ezoracle, into an organization
fork-exponential fork --group=kernel,extensions --exclude=ezoracle --target=my-org

# Fork everything into your own account, with an "exp-" prefix, default branches only
fork-exponential fork --all --target=my-user --prefix=exp- --default-branch-only

# Nightly sync from CI, failing the job when a fork has a conflict
fork-exponential sync --all --target=my-org --json > sync.json
```

## Authentication and token scopes

The token is read from `GITHUB_TOKEN`, then `GH_TOKEN`, then `gh auth token` (the GitHub CLI). It is
only sent in the `Authorization` header to `api.github.com`; the tool never prints or logs it. There is
deliberately no `--token` option, because command-line arguments are visible to other users of the machine.

- **Classic personal access token:** `public_repo` covers `fork`, `sync` and `status` for the public
  official repositories. Forking into an organization also needs you to be allowed to create
  repositories there.
- **Fine-grained token:** resource owner = the target account or organization; repository permissions
  *Administration: read and write* (creating forks), *Contents: read and write* (syncing) and
  *Metadata: read*.
- **`gh` CLI:** the default `gh auth login` scopes are enough.

`list` and `--dry-run` work without any token.

## Forking and licenses

A fork is a copy of the repository with its full history, under the same license. Most of Exponential is
licensed under the **GNU General Public License, version 2 or later**; some repositories use another
license, so check the `LICENSE` file of each fork. For GPL code, forking is always allowed. If you
distribute modified versions (including shipping them to customers), you must keep the license and the
copyright notices, license your changes under the GPL as well, and make the source available to everyone
you distribute it to. Keeping a public fork on GitHub covers that last point.

A fork is your project, not the official one: say so in its README if you publish changes, so that users
know where to report issues.

## The repository list

[`data/official-repos.json`](data/official-repos.json) lists every official repository with its group,
description, default branch, whether a working installation requires it, its license as GitHub detects
it, and the repository it was forked from (if any). Its format is described by
[`data/official-repos.schema.json`](data/official-repos.schema.json); `fork-exponential validate` checks a
list against it, plus the two rules a schema cannot express (each group is declared, names are unique).
The list was built from:

- the `require` section of the kernel's `composer.json` (all `se7enxweb/*` packages are marked required),
- the Officially Supported list of Exponential packages,
- the list of official Exponential clients,
- the public, non-archived repositories of the `se7enxweb` account (private repositories are never listed).

Groups: `kernel`, `extensions`, `themes` (themes and site packages), `clients` (clients and connectors),
`apps`, `tools`, `docs`, `infrastructure` and `distributions` (ready-to-run starters and platform distributions).

After editing it, run `composer docs` to regenerate `docs/official-repositories.md`; CI fails when the two
disagree.

## Documentation

- eZpedia article: https://ezpedia.exponential.earth/en/exp/fork-exponential
- Exponential documentation: https://doc.exponential.earth/exponential/6/technical-manual/installation/forking-the-official-repositories

## Contributing

See [CONTRIBUTING.md](CONTRIBUTING.md). Changes are listed in [CHANGELOG.md](CHANGELOG.md).

## License

GNU General Public License v2.0 or later. See [LICENSE](LICENSE).
