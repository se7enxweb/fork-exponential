# Usage

```
fork-exponential <command> [options]
```

| Command | What it does |
|---|---|
| `list` | Lists the official repositories by group. `--group`, `--required`, `--json`, `--names`, `--groups`. |
| `fork` | Forks (GitHub) or mirrors (other forges) the selected repositories into `--target`. Existing copies are skipped. |
| `sync` | Brings each copy up to date: GitHub merge-upstream, a mirror update, or the git engine. Diverged history is refused unless asked. |
| `status` | GitHub: commits ahead of and behind upstream. Mirrors: whether the default branch head matches GitHub. |
| `validate` | Checks a repository list against the schema. |
| `doctor` | Checks PHP, curl, the token, its scopes and the rate limit. |
| `completion <shell>` | Prints a bash, zsh or fish completion script. |
| `help [command]` | Usage. |

## Selecting repositories

`fork`, `sync` and `status` work on a selection. Nothing is selected by default.

| Option | Selects |
|---|---|
| `<name> ...` | the named repositories |
| `--group=a,b` | every repository in those groups |
| `--required` | only repositories a working installation requires (combines with `--group`) |
| `--all` | everything |
| `--exclude=a,b` | removes names from the selection |
| `-i`, `--interactive` | a menu of groups when nothing else was selected, and a confirmation before changes |

Copies are named like the original; `--prefix=<p>` and `--suffix=<s>` change that (`<p><name><s>`).

## Options

| Option | Meaning |
|---|---|
| `--target=<login>` | Organization or your own user account (GitHub); group/namespace or user (other forges). |
| `--forge=<forge>` | Target: `github` (default), `gitlab`, `gitea` or `forgejo`. See [forges](forges.md). |
| `--forge-url=<url>` | Address of the target GitLab, Gitea or Forgejo. |
| `--source-forge=<forge>`, `--source-url=<url>`, `--source-owner=<owner>` | Read the originals from GitLab or another account. |
| `--engine=auto\|api\|git` | `sync`/`status`: the forge's API, or git (see [forges](forges.md)). |
| `--all-branches`, `--two-way`, `--force-with-lease`, `--merge` | `sync`: every branch; push a copy that is ahead back; replace a diverged copy; merge on GitHub. |
| `--default-branch-only` | `fork` on GitHub: copy only the default branch. |
| `--dry-run` | Read and plan, change nothing. Works without a token (then existing copies are not checked). |
| `-y`, `--yes` | With `--interactive`: do not ask before changing anything. |
| `--json` | One JSON document on standard output, errors included. |
| `--concurrency=<n>` | Parallel reads, 1 to 32, default 8. Writes are always one at a time. |
| `--max-wait=<s>` | Longest wait for a rate limit reset, default 300 seconds. |
| `--no-cache` | Do not keep GitHub answers between runs. |
| `--data=<file>` | Use another repository list. |
| `-q`, `-v`, `-vv` | Errors only; progress; every HTTP request. |
| `--log-file=<file>` | Append every message as a JSON line (created with private permissions). |
| `--color`, `--no-color` | Force or disable colors (`NO_COLOR` is respected). |

Unknown options are rejected, with a suggestion for typos.

## Output

One line per repository: `PASS`, `SKIP` (already there, or nothing to sync), `DRY` (dry run) or `FAIL`,
then a `PASS:`/`FAIL:` summary. Diagnostics go to standard error. With `--json`:

```json
{
    "command": "fork",
    "dry_run": false,
    "ok": true,
    "counts": {"created": 2, "exists": 59},
    "results": [
        {"repository": "se7enxweb/ezfind", "fork": "my-org/ezfind", "result": "created", "message": "forked to my-org/ezfind"}
    ]
}
```

## Exit codes

| Code | Meaning |
|---|---|
| 0 | Everything succeeded or was skipped. |
| 1 | At least one repository failed; the others were processed. |
| 2 | Usage error (command, option, group, name, or an invalid repository list). |
| 3 | No token, the token was refused, or its scopes do not allow forking. |
| 4 | The rate limit is used up for longer than `--max-wait`. |
| 5 | The forge could not be reached, or kept failing after retries. |
| 70 | Internal error; please report it. |

## Examples

```bash
fork-exponential fork --required --target=my-org --dry-run
fork-exponential fork --group=kernel,extensions --exclude=ezoracle --target=my-org
fork-exponential fork --all --target=my-user --prefix=exp- --default-branch-only
fork-exponential sync --all --target=my-org --json > sync.json
fork-exponential status --group=themes --target=my-org
fork-exponential fork -i --target=my-org
```
