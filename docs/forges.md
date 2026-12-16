# GitHub, GitLab, Gitea and Forgejo in any direction

The **source** is where the originals are read from; the **target** is where the copies go. Each can be
GitHub or GitLab (gitlab.com or self-hosted); Gitea and Forgejo work as targets.

| Option | Default | Meaning |
|---|---|---|
| `--source-forge=github\|gitlab` | `github` | Where the originals live |
| `--source-url=<https address>` | `https://gitlab.com` for GitLab | A self-hosted GitLab source |
| `--source-owner=<account or group>` | the list owner (`se7enxweb`) | Read the originals from another account or group, for example your own copies |
| `--forge=github\|gitlab\|gitea\|forgejo` | `github` | Where the copies go |
| `--forge-url=<https address>` | `https://gitlab.com` for GitLab; required for Gitea/Forgejo | A self-hosted target |
| `--target=<account or group>` | | Organization, group (subgroups: `group/sub`) or user that holds the copies |

## What each direction does

| Source -> target | `fork` | `sync` (`--engine=auto`) | `status` |
|---|---|---|---|
| GitHub -> GitHub | real fork (forks API) | divergence check, then merge-upstream | ahead/behind (compare API) |
| GitHub -> GitLab | project imported from GitHub, pull mirroring requested | mirror update if the project is a pull mirror (Premium/Ultimate), otherwise the git engine | branch heads compared |
| GitLab -> GitLab, same host | GitLab fork (`POST /projects/:id/fork`) | git engine | branch heads compared |
| GitLab -> GitLab, other host | imported project, pull mirroring requested | as GitHub -> GitLab | branch heads compared |
| GitLab -> GitHub | new repository, filled with `git push` (all branches and tags, or `--default-branch-only`) | git engine | git engine |
| GitHub or GitLab -> Gitea/Forgejo | pull mirror (`POST /repos/migrate`) | `mirror-sync` | branch heads compared |

`status --engine=git` counts commits on both sides for any pair.

## The git engine

Where a forge has no way to sync, or when you ask for more control, the tool uses git itself:

1. The source and the copy are fetched into one bare repository in the cache directory
   (`~/.cache/fork-exponential/git`).
2. Every branch (the default branch, or all with `--all-branches`) is classified:

   | Class | Meaning | What happens |
   |---|---|---|
   | up to date | same commit | nothing |
   | create | branch missing in the copy | pushed |
   | fast-forward | the copy is behind | pushed |
   | copy ahead | the copy has extra commits | left alone; with `--two-way` pushed back to the source |
   | diverged | both sides have their own commits | **refused**, unless `--force-with-lease` |

3. Every push uses `--force-with-lease=<branch>:<commit seen>`: if somebody pushed in the meantime, the push
   is rejected instead of losing their work.
4. Tags that are missing in the copy are copied (never moved).
5. The result says what moved, for example `main 1a2b3c4..5d6e7f8 (+5)` or
   `main diverged: 3 commits only in the source, 2 only in the copy; nothing was overwritten`.

| Option (`sync`) | Effect |
|---|---|
| `--engine=auto\|api\|git` | `auto` (default): the forge's API where there is one, git otherwise; `api`: never git; `git`: always git |
| `--all-branches` | every branch of the source, not only the default branch |
| `--two-way` | a copy that is ahead is pushed back to the source (for a pair you own) |
| `--force-with-lease` | a diverged copy's branch is replaced by the source's |
| `--merge` | GitHub forks only: let merge-upstream merge diverged history instead of refusing |

The git engine needs git 2.31 or later (`fork-exponential doctor` checks).

## Two-way re-sync of your own pair

```bash
# your GitHub copies (my-org) <-> your GitLab copies (my-group), both ways, fast-forwards only
fork-exponential sync --all --source-owner=my-org --forge=gitlab --target=my-group --two-way

# see first
fork-exponential status --all --source-owner=my-org --forge=gitlab --target=my-group --engine=git
```

Diverged branches are reported and left alone; decide per repository, then rerun with
`--force-with-lease` (the source side wins) or fix the branch by hand.

## Tokens

| Side | Variables | Fallback |
|---|---|---|
| GitHub | `GITHUB_TOKEN`, `GH_TOKEN` | `gh auth token` |
| GitLab target | `GITLAB_TOKEN` (scopes `api`, `write_repository`) | `glab config get token --host <host>` |
| GitLab source | `GITLAB_SOURCE_TOKEN` (`read_api`, `read_repository`; public projects need none) | `glab config get token --host <host>` |
| Gitea | `GITEA_TOKEN` | |
| Forgejo | `FORGEJO_TOKEN` | `GITEA_TOKEN` |

Each token is only sent to its own host, in API headers and in git alike. git receives credentials as an
`Authorization` header scoped to the host's base URL, through `GIT_CONFIG_*` environment variables, never in
arguments or URLs (other users can read command lines, not environments).

## Limits

- GitHub has no pull mirrors: copies on GitHub of GitLab projects are kept current by `sync` (git engine).
- GitLab pull mirroring needs Premium or Ultimate; without it the import is one-time and `sync` uses git.
- Gitea/Forgejo pull mirrors are read-only, so they are updated by the forge, never pushed to.
- Mirrors copy every branch; `--default-branch-only` applies to copies on GitHub.

## In code

`Forge\Forge` is the target interface; `Forge\Source` the source. `GitHubForge` and `MirrorForge`
(`GitLabForge`, `GiteaForge`) extend `BaseForge`, which holds the git engine (`Git\PairSync`). Adding a forge
means one class and one entry in `Application::forges()`.
