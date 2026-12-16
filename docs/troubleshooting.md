# Troubleshooting

| Symptom | Cause and fix |
|---|---|
| Exit 3, "No GitHub token" | Set `GITHUB_TOKEN` or `GH_TOKEN`, or run `gh auth login`. |
| Exit 3, "scopes ... do not include public_repo or repo" | Create a classic token with `public_repo`, or a fine-grained token with Administration and Contents write. Run `doctor`. |
| "is another user" | GitHub can fork into your own account or an organization you belong to, not into another user's account. |
| Exit 4, rate limit | The hourly limit is used up. Wait for the reset, raise `--max-wait`, or rerun: existing forks are skipped and cached answers cost nothing. |
| `diverged: N commits only in the source, M only in the copy` | Both sides have their own commits; nothing was changed. Merge by hand, or rerun with `--force-with-lease` (the source wins) or, for GitHub forks, `--merge`. |
| `git could not push ... stale info` | Somebody pushed to the copy between the check and the push; rerun. |
| `this needs the git command line` | Install git 2.31 or later (`doctor` checks). |
| `FAIL ... merge conflict` on sync | The fork has commits that conflict with upstream. Merge by hand in a clone, then sync again. |
| `exists and is not a fork of` | A repository with that name already exists in the target. Use `--prefix`/`--suffix`, or rename it. |
| `forked to my-org/other-name` | The account already held a fork from the same network under another name; GitHub returns that one. |
| GitLab sync "needs GitLab Premium or Ultimate" | Pull mirroring is not part of GitLab Free; the project was imported once. |
| A new fork is empty right after `fork` | GitHub creates forks asynchronously; wait a minute before `sync` or `status`. |
| Exit 70 | A bug. Rerun with `-vv --log-file=run.jsonl` and open an issue with the log (it contains no token). |
