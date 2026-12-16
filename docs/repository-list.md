# The repository list

`data/official-repos.json` is the source of truth. Its format is described by
`data/official-repos.schema.json` (JSON Schema, draft-07).

```json
{
    "$schema": "./official-repos.schema.json",
    "version": 1,
    "owner": "se7enxweb",
    "groups": ["kernel", "extensions", "themes", "clients", "apps", "tools", "docs", "infrastructure", "distributions"],
    "repositories": [
        {
            "name": "exponential",
            "group": "kernel",
            "description": "...",
            "default_branch": "main",
            "required": true,
            "license": "GPL-2.0",
            "upstream": null,
            "sources": ["kernel", "curated"]
        }
    ]
}
```

| Field | Meaning |
|---|---|
| `name` | Repository name under `owner`. Unique, ignoring case. |
| `group` | One of `groups`. |
| `description` | 1 to 400 characters, no control characters. |
| `default_branch` | The branch `status` compares and mirrors follow. |
| `required` | A working Exponential installation needs it (the kernel and what its `composer.json` requires). |
| `license` | SPDX identifier as GitHub detects it, `other` when it cannot tell, `null` without a license file. |
| `upstream` | The repository this one was forked from, if any. |
| `sources` | Where the entry comes from (kernel requires, the Officially Supported list, the client list, ...). |

## Groups

| Group | Contents |
|---|---|
| `kernel` | The kernel, its installer and PHP floor packages, and the expcomponents libraries |
| `extensions` | Extensions |
| `themes` | Themes and site packages |
| `clients` | Clients and connectors (REST/GraphQL clients, framework integrations) |
| `apps` | Apps |
| `tools` | Tools (installers, this tool) |
| `docs` | Documentation sites and lists |
| `infrastructure` | Web server, package registry, App Store, project websites |
| `distributions` | Ready-to-run starters and platform distributions |

## Rules

Only public, non-archived repositories belong in the list. Every list is validated on load, the bundled
one and any `--data=<file>`; `fork-exponential validate [--data=<file>] [--json]` checks one without using
it. After editing the bundled list, run `composer docs` to regenerate
[official-repositories.md](official-repositories.md); CI fails when the two disagree.

## Your own list

`--data=<file>` accepts any file in the same format, for example a subset for your project or the
repositories of another account (`owner`). It is validated the same way.
