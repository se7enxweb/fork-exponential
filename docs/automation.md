# Automation

## Nightly sync in GitHub Actions

```yaml
name: Sync Exponential forks
on:
  schedule:
    - cron: '17 3 * * *'
  workflow_dispatch:
jobs:
  sync:
    runs-on: ubuntu-latest
    steps:
      - uses: shivammathur/setup-php@v2
        with:
          php-version: '8.3'
      - run: curl -LO https://github.com/se7enxweb/fork-exponential/releases/latest/download/fork-exponential.phar
      - run: php fork-exponential.phar sync --all --target=my-org --json > sync.json
        env:
          GITHUB_TOKEN: ${{ secrets.FORK_SYNC_TOKEN }}
      - uses: actions/upload-artifact@v4
        if: always()
        with:
          name: sync-report
          path: sync.json
```

The job fails (exit code 1) when a fork has a merge conflict; `sync.json` names it. Use a token stored as
a secret with `public_repo` scope, not the workflow's own `GITHUB_TOKEN`, which cannot write to other
repositories.

## Keeping a GitLab copy current

```yaml
      - run: php fork-exponential.phar sync --required --forge=gitlab --forge-url=https://git.example.com --target=exponential --json > sync.json
        env:
          GITLAB_TOKEN: ${{ secrets.GITLAB_TOKEN }}
```

Diverged branches fail the job (exit code 1) and are named in `sync.json`; nothing is overwritten.

## JSON

Every command takes `--json`. Standard output then carries exactly one document, also on errors:

```json
{"ok": false, "error": {"type": "rate-limit", "message": "...", "exit_code": 4}}
```

Diagnostics stay on standard error, so `--json > file` always gives valid JSON.

## Shell completion

```bash
eval "$(fork-exponential completion bash)"                         # ~/.bashrc
eval "$(fork-exponential completion zsh)"                          # ~/.zshrc
fork-exponential completion fish > ~/.config/fish/completions/fork-exponential.fish
```

## Logs

`--log-file=run.jsonl -vv` keeps every request (method, URL, status, time, remaining rate limit) as JSON
lines, without headers or bodies.
