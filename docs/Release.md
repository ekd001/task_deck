<!--
  - SPDX-FileCopyrightText: 2019 Nextcloud GmbH and Nextcloud contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
Releasing a new version works quite easy with [krankerl](https://github.com/ChristophWurst/krankerl) and [github-release](https://github.com/aktau/github-release) installed:

1. Run krankerl to build the package

```
krankerl package
```

2. Tag the release on GitHub

```
# For a prerelease
github-release release -u nextcloud -r task_deck -t v0.3.1 -p

# For a regular release
github-release release -u nextcloud -r task_deck -t v0.3.1
```

3. Upload the release package to GitHub

```
github-release upload -u nextcloud -r task_deck -t v0.3.1 -n task_deck.tar.gz -f build/artifacts/task_deck.tar.gz
```

4. Run krankerl to release the package to the app store (add `--nightly` for prerelease packages)

```
krankerl publish https://github.com/nextcloud/task_deck/releases/download/v0.3.1/task_deck.tar.gz  
```

## Release PR template

```
## Backports

- [ ] ...

## Translations

- [ ] ...

## Release

- [ ] Set proper Nextcloud versions in info.xml
- [ ] Update changelog
- [ ] Build test release
- [ ] Tested on 
  - [ ] Nextcloud 13
  - [ ] Nextcloud 14
  - [ ] Nextcloud 15
- [ ] Merge
- [ ] Build final release
- [ ] Publish release
- [ ] Upload to the app store
```
