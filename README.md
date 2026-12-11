# DokuWiki Pagemod Plugin

Additional action for the [Bureaucracy plugin](https://www.dokuwiki.org/plugin:bureaucracy):
the input of a form is added to an existing page, before or after a template block in that page.

Originally written by Baseline IT (https://github.com/BaselineIT/dokuwiki-pagemod).

**This is an unofficial fork** with bug fixes, security fixes and new features. It is not the
version listed on dokuwiki.org, it is provided as is - use it if you like. The documentation at
https://www.dokuwiki.org/plugin:pagemod describes the original plugin, this README describes the
fork.

## Requirements

- DokuWiki 2026-07-14 "Mort" or newer (PHP 8.2 or newer), like the current bureaucracy plugin
- Bureaucracy plugin

> **Announcement:** a future release will require **edit** permission on the target page by
> default; read permission will no longer be enough (see [Permissions](#permissions)).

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
| `<pagemod section output_overwrite>`    | after the block, replaces the output of the previous submission |

- `output_overwrite` keeps its output between the hidden markers `<pagemodout section>` and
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

| Setting               | Value            | Meaning                                                                 |
|-----------------------|------------------|-------------------------------------------------------------------------|
| `required_permission` | `auto` (default) | for now like `read`; **a future release requires edit permission**      |
|                       | `read`           | reading the target page is enough to modify it via a form (kept)        |
|                       | `edit`           | the user needs edit permission on the target page                       |

**Announcement:** with `auto`, a future release will require edit permission on the target page:
only users who may edit a page can modify it via a form, read permission is no longer enough.
Until then, every modification with read permission only is logged as deprecated (admin page
*Logs*, log *deprecated*), so the affected forms and pages can be found. To prepare:

- grant edit permission on the target pages to the users of the forms, or
- set `required_permission` to `read` to keep the current behaviour after the change.

With `auto` and `read` anyone who can read a page that contains a `<pagemod>` block and can use a form
targeting it can add content to that page. This includes forms created by users on pages
they can edit. If the page argument contains placeholders, the user chooses the target page with
the form input. Protect such pages by restricting access to the form pages, or set
`required_permission` to `edit`.

Creating a page with `createPage` needs create permission on the page and read permission on
the template, independent of `required_permission`.

If the `runas` option of the bureaucracy plugin is set, the higher permission of the user and of
that (virtual) user counts, for the page and for uploaded files.

## Compatibility

An update must not change forms and pages that work. Everything that worked with former versions
works the same way:

- Section arguments are cleaned like before (`"My Section"` matches `<pagemod my_section>`).
- A missing section or section argument does not stop the form: the page stays unchanged and the
  form succeeds like before, only a notice is shown.
- Former versions cleaned placeholders in the arguments (`cst_@@Customer@@` became `cst_customer`).
  If the page or section of the replaced argument does not exist but the cleaned one does, the
  cleaned one is used like before.
- `output_replace` was never a mode and works like the default mode, as before. The new mode is
  called `output_overwrite`.
- The value of a `file` field is the file name like before, as long as the file is stored in the
  namespace of the page (default). If a file can not be stored (no upload permission), a notice
  is shown and the form works like before.
- The `runas` option never gives less permission than the user had before.
- Other unknown arguments of the action are ignored like before.

Changed on purpose, because it was broken before:

- Form input containing `<pagemod` or `</pagemod` is saved as `%%<%%pagemod`, it can no longer
  create or break blocks.
- Blocks with upper case ids or `-` in their id are found and hidden (before they never matched,
  ids with `-` were shown as text).

## Installation

The extension manager installs and updates the original plugin from dokuwiki.org, not this fork.
Install the fork manually, it replaces an installed original (same folder `lib/plugins/pagemod/`):

- Extension manager, tab *Manual Install*, URL
  `https://github.com/LMS235/dokuwiki-pagemod/archive/refs/heads/master.zip`, or
- download the ZIP and upload it there, or unpack it into `lib/plugins/pagemod/` - if the folder
  is called different it will not work!

Updates of the fork are installed the same way. Existing forms and pages keep working, see
[Compatibility](#compatibility). Please refer to https://www.dokuwiki.org/plugins for additional
info on how to install plugins in DokuWiki.

## Changes in this fork (2026-12-11)

Fixes and features from the issues and pull requests of the original repository:

- Placeholders in the page and section argument ([#12](https://github.com/BaselineIT/dokuwiki-pagemod/issues/12), [#20](https://github.com/BaselineIT/dokuwiki-pagemod/issues/20), [#28](https://github.com/BaselineIT/dokuwiki-pagemod/pull/28), [#39](https://github.com/BaselineIT/dokuwiki-pagemod/pull/39))
- Section ids may contain `-` ([#44](https://github.com/BaselineIT/dokuwiki-pagemod/issues/44))
- Option `noredirect` ([#52](https://github.com/BaselineIT/dokuwiki-pagemod/issues/52), [#7](https://github.com/BaselineIT/dokuwiki-pagemod/pull/7))
- Option `createPage <template>` creates a missing page from a template ([#47](https://github.com/BaselineIT/dokuwiki-pagemod/pull/47))
- Mode `output_overwrite` ([#6](https://github.com/BaselineIT/dokuwiki-pagemod/issues/6), [#14](https://github.com/BaselineIT/dokuwiki-pagemod/issues/14), [#11](https://github.com/BaselineIT/dokuwiki-pagemod/pull/11))
- Uploads of `file` fields are stored ([#31](https://github.com/BaselineIT/dokuwiki-pagemod/issues/31), [#36](https://github.com/BaselineIT/dokuwiki-pagemod/pull/36))
- The `runas` option of the bureaucracy plugin is used, never with less permission than before ([#30](https://github.com/BaselineIT/dokuwiki-pagemod/issues/30)); it was read from the
  configuration of this plugin before
- A notice is shown when the section is missing ([#37](https://github.com/BaselineIT/dokuwiki-pagemod/issues/37)), the form still succeeds as before
- Translation updates from translate.dokuwiki.org (de, de-informal, ja, ko, ru, sk, sv)

Further changes:

- Option `required_permission` (`auto`, `read`, `edit`); announcement: `auto` (default) will require
  edit permission in a future release, modifications with read permission only are logged as deprecated
- Requires DokuWiki 2026-07-14 "Mort" or newer, like the current bureaucracy plugin; installations
  on older DokuWiki versions keep the former pagemod release
- Form input can no longer create or break `<pagemod>` blocks
- Concurrent submissions no longer overwrite each other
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
