# MyRepo snippet templates

These are the default templates of the snippet:

- `github.html`: `&show=github`, parameter `&tpl`
- `changelog.row.html`: one version of `&show=changelog`, parameter `&tpl`
- `changelog.outer.html`: container of the changelog, parameter `&outerTpl`

**Do not edit these files: updating MyRepo overwrites them.** Copy a file with another name in this folder (for example
`github.custom.html`) or paste it into a chunk, then use it:

    [[MyRepo? &show=`github` &tpl=`@FILE:github.custom.html`]]
    [[MyRepo? &show=`github` &tpl=`chunkName`]]

`@FILE:` also accepts a path from the site root, for example `@FILE:assets/templates/mysite/github.html`.

## Placeholders

- `github`: `[+repo+]` `[+url+]` `[+issues_url+]` `[+stars+]` `[+forks+]` `[+issues+]` `[+downloads+]` (ZIP files attached to all the releases; empty if none, or if *Show downloads* is not `all` in the module configuration) `[+license+]` `[+pushed+]` (last commit) `[+updated+]` (last reading of GitHub)
- `changelog`, version: `[+version+]` `[+date+]` `[+date_iso+]` `[+file+]` `[+notes+]` `[+open+]` (`open` for the first version) `[+num+]`
- `changelog`, container: `[+rows+]` `[+releases_url+]`
- Labels, in the language of `&lang` (`en`, `it`, `de`, `es`, `fr`, `nl`, `ru`, `uk`): `[+l_stars+]` `[+l_forks+]` `[+l_issues+]` `[+l_license+]` `[+l_pushed+]` `[+l_report+]` `[+l_download+]` `[+l_downloads+]` `[+l_all+]`

A part that must appear only when a value is not empty goes between `<!-- if license -->` and `<!-- /if license -->`.
