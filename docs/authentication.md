# Authentication and token scopes

## Where the token comes from

GitHub: `GITHUB_TOKEN`, then `GH_TOKEN`, then `gh auth token` (the GitHub CLI). GitLab: `GITLAB_TOKEN`
(target) and `GITLAB_SOURCE_TOKEN` (source), then `glab config get token --host <host>`. Gitea:
`GITEA_TOKEN`; Forgejo: `FORGEJO_TOKEN` (falls back to `GITEA_TOKEN`). Each token only goes to its own host.

There is no `--token` option on purpose: command-line arguments are visible to every user of the machine
(`ps`), and they end up in shell history.

`list`, `validate`, `completion` and `--dry-run` work without a token.

## GitHub scopes

| Token | What it needs |
|---|---|
| Classic personal access token | `public_repo`. `repo` works too but grants far more (private repositories); `doctor` warns about it. |
| Fine-grained personal access token | Resource owner = the target account or organization. Repository permissions: Administration read and write (create forks), Contents read and write (sync), Metadata read. |
| `gh` CLI | The default `gh auth login` scopes are enough. |

Forking into an organization also needs you to be allowed to create repositories there.

Before `fork` changes anything, the tool reads the token's scopes from GitHub (`X-OAuth-Scopes`). If a
classic token has neither `public_repo` nor `repo`, it stops with exit code 3. Fine-grained and app
tokens do not report scopes; `doctor` says so.

## doctor

```
$ fork-exponential doctor
PASS php        PHP 8.4.3
PASS curl       curl 8.11.1
PASS token      a classic personal access token is configured
PASS account    signed in as my-user
PASS scopes     scopes: public_repo, read:org
PASS rate-limit 4987 of 5000 requests left in this hour
```

The token kind is told from GitHub's documented prefixes (`ghp_`, `github_pat_`, `gho_`, ...); the token
itself is never printed.

## Other forges

| Forge | Token |
|---|---|
| GitLab target | personal, group or project access token with scopes `api` and `write_repository` (the git engine pushes) |
| GitLab source | `read_api` and `read_repository`; none for public projects |
| Gitea, Forgejo | access token with write access to repositories and organizations |
