# Security

## Tokens

- Read from environment variables or the `gh` CLI only; there is no command-line option for a token.
- Sent only in the `Authorization` (GitHub, Gitea, Forgejo) or `PRIVATE-TOKEN` (GitLab) header, and only to
  the forge it belongs to. Redirects are never followed, so a token cannot be carried to another host.
- Never printed, logged or cached. Every message passes through a redactor that removes the token in use
  and anything shaped like a GitHub or GitLab token. Debug logs contain method, URL, status and timing,
  never headers or bodies.
- `doctor` tells the token's kind and scopes without showing it, and warns when the token grants more
  than needed (`repo`, `delete_repo`, `admin:org`, `workflow`). `public_repo` is enough.

## git

- The git engine runs `git` without a shell, with prompts disabled. Credentials reach it as an
  `Authorization` header scoped to each host's base URL through `GIT_CONFIG_*` environment variables, never
  as arguments or inside URLs.
- Every push uses `--force-with-lease` against the commit just seen; diverged history is only replaced with
  `--force-with-lease` given explicitly.
- The work repositories live in the cache directory, created with private permissions.

## Network

- HTTPS with certificate and host name verification. Plain HTTP only for a forge on `localhost`.
- `--forge-url` may not contain credentials, a query or a fragment.
- Writes (creating forks or mirrors, syncing) are never retried after a network error, so nothing is
  created twice; the next run's existence check picks up anything that did get created.

## Data

- Repository lists, bundled or `--data`, are validated before use: names, branches and owners must match
  strict patterns, and every value is URL-encoded when it becomes part of an API path.
- Descriptions may not contain control characters, and messages that quote API answers are stripped of
  them, so neither can send escape sequences to your terminal.
- The cache (`$XDG_CACHE_HOME/fork-exponential`, or `~/.cache/fork-exponential`) is created with
  private permissions (0700 directory, 0600 files) and holds only URL, ETag, content type and the public
  response body. Cached answers are only used after GitHub confirms them (`304`). Log files are created
  with 0600.

## Reporting a vulnerability

See [SECURITY.md](../SECURITY.md).
