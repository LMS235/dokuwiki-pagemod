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
action pagemod <page> <section> [noredirect] [createPage <template>]
textbox "Name"
submit
</form>
```

| Argument     | Meaning                                                                          |
|--------------|----------------------------------------------------------------------------------|
| `<page>`     | page to modify, resolved relative to the form page; `_self` = form page          |
| `<section>`  | id of the `<pagemod>` block(s) to fill: letters, digits, `_` and `-` (case is ignored) |
| `noredirect` | optional: stay on the form page and show the thanks message of the form          |
| `createPage <template>` | optional: create a missing page from the template page, then add the output |

Page, section and template may contain placeholders, e.g. `action pagemod customers:@@Customer@@ billable`.

Example: one page per case, created on the first report and extended on every further report:

```
action pagemod cases:@@Case@@ add_report createPage templates:report
```

- The template is copied unchanged and must contain a `<pagemod>` block of the section,
  otherwise nothing is created. The template is not used when the page exists.

Target page:

```
<pagemod section>
  * @@Name@@ (@@meta.user@@, @@meta.date@@)
</pagemod>
```

- The block is not shown on the page. On every form submission its content, with the placeholders
  replaced, is added to the page:

| Block                                 | Output                                                      |
|---------------------------------------|-------------------------------------------------------------|
| `<pagemod section>`                   | before the block (newest entry last)                        |
| `<pagemod section output_after>`      | after the block (newest entry first)                        |
| `<pagemod section output_replace>`    | after the block, replaces the output of the previous submission |

- `output_replace` keeps its output between the hidden markers `<pagemodout section>` and
  `</pagemodout>` directly after the block. Content edited by hand between the markers is replaced
  on the next submission.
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

- Form input can not create, open or close `<pagemod>` blocks or output markers: `<pagemod` in
  the input is saved as `%%<%%pagemod`.
- Several forms can modify different blocks of the same page.
- `file` fields: the uploaded file is stored in the namespace given in the field, default the
  namespace of the modified page; the placeholder is replaced with the media id, e.g.
  `{{@@Attachment@@}}`. An existing file is not overwritten, the new file gets a timestamp in its
  name. The user (or the `runas` user) needs upload permission in that namespace.

## Permissions

| Setting               | Value            | Meaning                                                   |
|-----------------------|------------------|-----------------------------------------------------------|
| `required_permission` | `read` (default) | reading the target page is enough to modify it via a form |
|                       | `edit`           | the user needs edit permission on the target page         |

With `read` anyone who can read a page that contains a `<pagemod>` block and can use a form
targeting it can add content to that page. This includes forms created by users on pages
they can edit. If the page argument contains placeholders, the user chooses the target page with
the form input. Protect such pages by restricting access to the form pages, or set
`required_permission` to `edit`.

Creating a page with `createPage` needs create permission on the page and read permission on
the template, independent of `required_permission`.

If the `runas` option of the bureaucracy plugin is set, the permissions of that (virtual) user are
checked instead of the permissions of the user, for the page and for uploaded files.

## Installation

If you install this plugin manually, make sure it is installed in
`lib/plugins/pagemod/` - if the folder is called different it
will not work! Please refer to https://www.dokuwiki.org/plugins for additional info
on how to install plugins in DokuWiki.

## Changes in 2026-12-09

Fixes and features from the issues and pull requests of the original repository:

- Placeholders in the page and section argument ([#12](https://github.com/BaselineIT/dokuwiki-pagemod/issues/12), [#20](https://github.com/BaselineIT/dokuwiki-pagemod/issues/20), [#28](https://github.com/BaselineIT/dokuwiki-pagemod/pull/28), [#39](https://github.com/BaselineIT/dokuwiki-pagemod/pull/39))
- Section ids may contain `-` ([#44](https://github.com/BaselineIT/dokuwiki-pagemod/issues/44))
- Option `noredirect` ([#52](https://github.com/BaselineIT/dokuwiki-pagemod/issues/52), [#7](https://github.com/BaselineIT/dokuwiki-pagemod/pull/7))
- Option `createPage <template>` creates a missing page from a template ([#47](https://github.com/BaselineIT/dokuwiki-pagemod/pull/47))
- Mode `output_replace` ([#6](https://github.com/BaselineIT/dokuwiki-pagemod/issues/6), [#14](https://github.com/BaselineIT/dokuwiki-pagemod/issues/14), [#11](https://github.com/BaselineIT/dokuwiki-pagemod/pull/11))
- Uploads of `file` fields are stored ([#31](https://github.com/BaselineIT/dokuwiki-pagemod/issues/31), [#36](https://github.com/BaselineIT/dokuwiki-pagemod/pull/36))
- The `runas` option of the bureaucracy plugin is used ([#30](https://github.com/BaselineIT/dokuwiki-pagemod/issues/30)); it was read from the
  configuration of this plugin before
- Missing arguments give an error instead of silently doing nothing ([#37](https://github.com/BaselineIT/dokuwiki-pagemod/issues/37))
- Translation updates from translate.dokuwiki.org (de, de-informal, ja, ko, ru, sk, sv)

Further changes:

- Option `required_permission`: require edit permission on the target page
- Form input can no longer create or break `<pagemod>` blocks
- Concurrent submissions no longer overwrite each other
- Error messages for a missing section or missing arguments; nothing is saved then
- Section ids are compared case-insensitively (blocks with upper case ids never matched before)
- The existence of pages without read permission is no longer revealed
- No PHP warnings for anonymous users (`@@meta.user.mail@@`, `@@meta.user.name@@`)
- No deprecation log entries on current DokuWiki versions
- Code style according to the DokuWiki coding standard (PSR-12), automated tests

----

Copyright (C) Baseline IT, Florian Lamml

This program is free software; you can redistribute it and/or modify it under the terms of the
GNU General Public License as published by the Free Software Foundation; version 2 of the License.
See the LICENSE file for details.
