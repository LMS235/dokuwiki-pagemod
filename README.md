# DokuWiki Pagemod Plugin

Additional action for the [Bureaucracy plugin](https://www.dokuwiki.org/plugin:bureaucracy):
the input of a form is added to an existing page, before or after a template block in that page.

Originally written by Baseline IT (https://github.com/BaselineIT/dokuwiki-pagemod),
maintained in this fork since 2026-12.

All documentation for this plugin can be found at
https://www.dokuwiki.org/plugin:pagemod

## Requirements

- DokuWiki 2020-07-29 "Hogfather" or newer
- Bureaucracy plugin

## Usage

Form (bureaucracy syntax):

```
<form>
action pagemod <page> <section>
textbox "Name"
submit
</form>
```

| Argument    | Meaning                                                                   |
|-------------|---------------------------------------------------------------------------|
| `<page>`    | page to modify, resolved relative to the form page; `_self` = form page   |
| `<section>` | id of the `<pagemod>` block(s) to fill, letters, digits and `_` (case is ignored) |

Target page:

```
<pagemod section>
  * @@Name@@ (@@meta.user@@, @@meta.date@@)
</pagemod>
```

- The block is not shown on the page. On every form submission its content, with the placeholders
  replaced, is inserted before the block, with `<pagemod section output_after>` after the block.
- All bureaucracy placeholders can be used (`@@Label@@`, `@USER@`, `@DATE(...)@`, ...).
- Additional placeholders:

| Placeholder                | Value                                   |
|----------------------------|-----------------------------------------|
| `@@meta.date@@`            | current date (`d/m/Y`)                  |
| `@@meta.datetime@@`        | current date and time (ISO 8601)        |
| `@@meta.date.format.<f>@@` | current date in PHP `date()` format `<f>` |
| `@@meta.user@@`            | login of the user                       |
| `@@meta.user.name@@`       | full name of the user                   |
| `@@meta.user.mail@@`       | email address of the user               |
| `@@meta.page@@`            | id of the form page                     |
| `@@meta.page.namespace@@`  | namespace of the form page              |
| `@@meta.page.name@@`       | name of the form page without namespace |

- Form input can not create, open or close `<pagemod>` blocks: `<pagemod` in the input is
  saved as `%%<%%pagemod`.
- Several forms can modify different blocks of the same page.

## Permissions

| Setting               | Value            | Meaning                                                   |
|-----------------------|------------------|-----------------------------------------------------------|
| `required_permission` | `read` (default) | reading the target page is enough to modify it via a form |
|                       | `edit`           | the user needs edit permission on the target page         |

With `read` anyone who can read a page that contains a `<pagemod>` block and can use a form
targeting it can add content to that page. This includes forms created by users on pages
they can edit. Protect such pages by restricting access to the form pages, or set
`required_permission` to `edit`.

If the `runas` option of the bureaucracy plugin is set, the permissions of that user are checked.

## Installation

If you install this plugin manually, make sure it is installed in
`lib/plugins/pagemod/` - if the folder is called different it
will not work! Please refer to https://www.dokuwiki.org/plugins for additional info
on how to install plugins in DokuWiki.

## Changes in 2026-12-09

- Option `required_permission`: require edit permission on the target page
- Form input can no longer create or break `<pagemod>` blocks
- Concurrent submissions no longer overwrite each other
- Error messages for a missing section or missing arguments; nothing is saved then
- Section ids are compared case-insensitively (blocks with upper case ids never matched before)
- The existence of pages without read permission is no longer revealed
- No PHP warnings for anonymous users (`@@meta.user.mail@@`, `@@meta.user.name@@`)
- No deprecation log entries on current DokuWiki versions
- German translation
- Code style according to the DokuWiki coding standard (PSR-12), automated tests

----

Copyright (C) Baseline IT, Florian Lamml

This program is free software; you can redistribute it and/or modify it under the terms of the
GNU General Public License as published by the Free Software Foundation; version 2 of the License.
See the LICENSE file for details.
