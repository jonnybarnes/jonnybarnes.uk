---
name: release
description: Release jonnybarnes.uk by raising and merging the [MTM] pull request from develop to main on forge, then creating the version tag and Forgejo pre-release. Use only when the user explicitly asks to do, cut or publish a release, or types /release. Never start one because work was merged to develop.
argument-hint: "[version, e.g. v0.94]"
---

# Release

Merges `develop` into `main`, then tags `main` and publishes a Forgejo pre-release.

Everything happens on the `forge` remote, using the `fj` CLI from the repo root. Don't use `gh`. `fj release` commands need `-R forge`. `fj pr` commands reject it and use the current branch's upstream instead, so stay on `develop`, which tracks forge.

## 1. Check it's ready

```sh
git status -sb                # must be clean before switching
git switch develop
git fetch --prune --tags forge
git log --no-merges --format='%h %s%n%b' forge/main..forge/develop
git rev-list --left-right --count develop...forge/develop
git tag --sort=-v:refname | head -5
fj pr search --state open
```

Stop and tell the user if:

- there is nothing in `forge/main..forge/develop`
- the working tree has uncommitted changes, or local `develop` differs from `forge/develop`
- there are other open PRs into `develop` that they may want in this release (ask, don't assume)

If a `develop` to `main` PR is already open, use it instead of raising another. If the last release stopped partway (the PR is merged but `main` has no tag), carry on from step 5.

Then run `./vendor/bin/sail test`. Stop if anything fails. CI on forge also runs the linters and tests on the release PR, which step 4 waits for.

## 2. Draft the release

- **Version:** use the one given as an argument. Otherwise suggest the next one after the latest tag:
  - minor (`v0.93` to `v0.94`) for new features or noticeable changes to the site
  - patch (`v0.93` to `v0.93.1`) for fixes, or dependency updates on their own
- **Title:** a short plain summary, such as `Improve WebMention logic`. The PR title is the same with `[MTM] ` in front; the release title has no prefix.
- **Notes:** one to four short plain lines on what changed for the site or its maintenance, not a list of commits. Mention security fixes. Use the same text for the PR and the release.

## 3. Confirm once

Show the user the version, title, notes and included commits, and ask them to approve merging to `main` and publishing the pre-release. Do nothing on forge before they say yes. That approval covers steps 4 and 5; ask again only if something changes.

## 4. Raise and merge the PR

```sh
fj pr create --base main --head develop --body="<notes>" "[MTM] <title>"
fj pr status <number>                    # repeat until no check is pending
fj pr merge --method merge <number>      # only once every check has passed
```

- Write `--body="<notes>"` with the `=`. Without it, `fj` reads notes that start with `-` as an option and fails.
- Wait for both CI checks, "ESLint and Stylelint" and "Pint and PHPUnit", to pass before merging. They usually take about two minutes. If one fails, or they're still pending after ten minutes, stop and report it.
- End the PR body with the usual attribution line. Leave it out of the release notes.
- Use `--method merge`, so `main` keeps its merge commit.
- **Never pass `--delete` / `-d` to `fj pr merge`.** It would delete `develop`.
- If the PR has conflicts or can't be merged, stop and report it. Don't force anything.

Check the merge landed before tagging:

```sh
git fetch forge
git rev-list --count forge/main..forge/develop   # must be 0
git log -1 --format='%h %s' forge/main           # must be the new merge commit
```

## 5. Tag and publish the pre-release

This creates the tag on `main` and the release together, as the web UI does:

```sh
fj release create -R forge --create-tag=<version> --branch main --prerelease --body="<notes>" "<title>"
```

Always give `--body=` a value, or it opens an editor. Never move or reuse an existing tag. If the version is taken, stop and ask.

## 6. Verify and sync

```sh
git fetch --tags forge
git rev-parse <version>^{commit} forge/main      # must match
fj release view -R forge --by-tag <version>
fj release list -R forge --include-prerelease | head -1   # must say (prerelease)
git fetch . forge/main:main                      # fast-forward local main; stay on develop
```

## 7. Report

Give the version, and links to the PR and release:

- `https://forge.jonnybarnes.uk/jonny/jonnybarnes.uk/pulls/<number>`
- `https://forge.jonnybarnes.uk/jonny/jonnybarnes.uk/releases/tag/<version>`

Say that this doesn't deploy the site: that's done separately, by a script on the production server.

GitHub is only a manual backup. Offer to update it, and push only if they say yes: `git push github main develop <version>`.
