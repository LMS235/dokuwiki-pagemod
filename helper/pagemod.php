<?php

/**
 * Simple page modifying action for the bureaucracy plugin
 *
 * Form syntax: action pagemod <page> <section> [noredirect] [createPage <template>]
 *
 * Inserts the content of every <pagemod section>...</pagemod> block of the
 * target page before the block, after it ("output_after") or replaces the
 * previous output ("output_overwrite"), with the bureaucracy and @@meta.*@@
 * placeholders replaced.
 *
 * @license GPL 2 (http://www.gnu.org/licenses/gpl.html)
 * @author  Darren Hemphill <darren@baseline-remove-this-it.co.za>
 */

use dokuwiki\File\MediaResolver;
use dokuwiki\File\PageResolver;
use dokuwiki\Logger;

class helper_plugin_pagemod_pagemod extends helper_plugin_bureaucracy_action
{
    /** @var string characters allowed in section ids (regex character class content) */
    public const SECTION_CHARS = '\w-';

    /** @var string section id of the form (lower case) */
    protected $template_section_id = '';

    /**
     * Handle the user input [required]
     *
     * @param helper_plugin_bureaucracy_field[] $fields the list of fields in the form
     * @param string                            $thanks the thank you message as defined in the form
     *                                                  or default one. Might be modified by the action
     *                                                  before returned
     * @param array                             $argv   additional arguments passed to the action
     * @return bool|string false on error, $thanks on success
     */
    public function run($fields, $thanks, $argv)
    {
        global $ID;

        // prepare replacements
        $this->prepareNamespacetemplateReplacements();
        $this->prepareDateTimereplacements();
        $this->prepareLanguagePlaceholder();
        $this->prepareNoincludeReplacement();
        $this->prepareFieldReplacements($fields);

        // handle arguments, both may contain placeholders like @@Label@@
        // (the section id is cleaned like in all former versions, e.g. "My Section" => "my_section")
        $rawPage = trim((string)array_shift($argv));
        $rawSection = (string)array_shift($argv);
        $page = trim($this->replaceArgument($rawPage));
        $section = strtolower(cleanID($this->replaceArgument($rawSection)));
        $legacySection = strtolower(cleanID($rawSection));
        $options = $this->parseOptions($argv);
        if ($page === '' || $options === null) {
            msg($this->getLang('e_arguments'), -1);
            return false;
        }
        $page = $this->resolvePage($page);

        // former versions did not replace placeholders in the page argument but cleaned them
        // ("cst_@@Customer@@" => "cst_customer"): forms relying on that keep working
        if ($options['template'] === null && $rawPage !== '' && !page_exists($page)) {
            $legacyPage = $this->resolvePage($rawPage);
            if ($legacyPage !== $page && page_exists($legacyPage)) $page = $legacyPage;
        }

        // check auth
        //
        // Up to now READ access to the page is enough to modify it via this method (setting
        // "required_permission" = auto or read). This allows admins to let people modify a page only
        // via a certain form. With "auto" this changes to EDIT access in a future release (announced).
        $auth = $this->aclcheck($page);
        if ($auth < $this->getRequiredPermission()) {
            msg($this->getLang('e_denied'), -1);
            return false;
        }
        $this->announceEditPermission($auth, $page);

        // read (or create), modify and save the page in one step, concurrent submissions must not get lost
        // (io_saveFile() locks the page file itself, so a different lock name is needed)
        $lock = wikiFN($page) . '.pagemod';
        io_lock($lock);
        try {
            $template = $this->loadPage($page, $options['template']);
            if ($template === null) return false;
            // same for the section argument ("sec_@@Label@@" => "sec_label")
            if (!$this->hasSection($template, $section) && $this->hasSection($template, $legacySection)) {
                $section = $legacySection;
            }
            if ($this->hasSection($template, $section)) {
                // uploaded files are stored only when the page will be modified
                $this->processUploads($fields, $page);

                // do the replacements
                $modified = $this->updatePage($template, $section);
                if ($modified === null) {
                    msg(sprintf($this->getLang('e_failedtoparse'), hsc($page)), -1);
                    return false;
                }

                saveWikiText($page, $modified, sprintf($this->getLang('summary'), $ID));
            } else {
                // former versions saved the page unchanged without a message and the form succeeded,
                // so forms with further actions keep working - only a notice is added
                msg(sprintf($this->getLang('e_nosection'), hsc($section), hsc($page)), 2);
            }
        } finally {
            io_unlock($lock);
        }

        // stay on the form page and show the thanks message of the form
        if ($options['noredirect']) return $thanks;

        // thanks message with redirect
        $url = json_encode(
            wl($page, '', false, '&'),
            JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES
        );
        return sprintf(
            $this->getLang('pleasewait'),
            '<script>location.replace(' . $url . ');</script>', // javascript redirect
            html_wikilink($page) // fallback link
        );
    }

    /**
     * Parse the optional arguments after page and section
     *
     * @param array $argv remaining action arguments
     * @return array|null ['noredirect' => bool, 'template' => string|null], null on invalid arguments
     */
    protected function parseOptions($argv)
    {
        $options = ['noredirect' => false, 'template' => null];
        while ($argv) {
            $option = strtolower(trim((string)array_shift($argv)));
            if ($option === 'noredirect') {
                $options['noredirect'] = true;
            } elseif ($option === 'createpage') {
                // the template page may contain placeholders as well
                $template = trim($this->replaceArgument((string)array_shift($argv)));
                if ($template === '') return null;
                $options['template'] = $this->resolvePage($template);
            }
            // other arguments were always ignored, existing forms keep working
        }
        return $options;
    }

    /**
     * Get the content of the page to modify, or of the template if the page has to be created
     *
     * Must be called while holding the lock of the page.
     *
     * @param string      $page     page to modify
     * @param string|null $template template page for a missing page (createPage), null: no creation
     * @return string|null content, null on error (a message is shown)
     */
    protected function loadPage($page, $template)
    {
        if (page_exists($page)) {
            $content = rawWiki($page);
            if ($content === '') {
                msg(sprintf($this->getLang('e_template'), hsc($page)), -1);
                return null;
            }
            return $content;
        }

        // checked after the ACL of the page, so the existence of hidden pages is not revealed
        if ($template === null) {
            msg(sprintf($this->getLang('e_pagenotexists'), html_wikilink($page)), -1);
            return null;
        }
        if ($this->aclcheck($page) < AUTH_CREATE) {
            msg($this->getLang('e_denied'), -1);
            return null;
        }
        $content = '';
        if ($this->aclcheck($template) >= AUTH_READ && page_exists($template)) {
            $content = rawWiki($template);
        }
        if ($content === '') {
            msg(sprintf($this->getLang('e_notemplate'), hsc($template)), -1);
            return null;
        }
        return $content;
    }

    /**
     * (callback) Returns replacement for meta variables (value generated at execution time)
     *
     * @param string[] $arguments regex match of @@meta.<label>@@
     * @return string
     */
    public function getMetaValue($arguments)
    {
        global $INFO;

        $label = $arguments[1];
        if ($label === 'date') {
            return date('d/m/Y');
        }
        if ($label === 'datetime') {
            return date('c');
        }
        if (preg_match('/^date\.format\.(.*)$/', $label, $matches)) {
            return date($matches[1]);
        }
        if ($label === 'user' || $label === 'user.id') {
            return (string)($INFO['client'] ?? '');
        }
        if (preg_match('/^user\.(mail|name)$/', $label, $matches)) {
            return (string)($INFO['userinfo'][$matches[1]] ?? '');
        }
        if ($label === 'page' || $label === 'page.id') {
            return (string)($INFO['id'] ?? '');
        }
        if ($label === 'page.namespace') {
            return (string)($INFO['namespace'] ?? '');
        }
        if ($label === 'page.name') {
            return noNS((string)($INFO['id'] ?? ''));
        }
        return '';
    }

    /**
     * (callback) Build the replacement of a <pagemod> block and its previous output
     *
     * @param string[] $matches full match, section id, parameters, content, previous output_overwrite output
     * @return string
     */
    public function parsePagemod($matches)
    {
        [$fullText, $id, $params, $contents, $previous] = $matches + ['', '', '', '', ''];
        $block = substr($fullText, 0, strlen($fullText) - strlen($previous));

        // only blocks of the submitted form are changed (allows several forms to update a page)
        if (strtolower($id) !== $this->template_section_id) {
            return $fullText;
        }

        $params = array_map('trim', explode(',', $params));

        // replace meta variables, then bureaucracy variables (each block keeps its own <noreplace> parts)
        $output = preg_replace_callback('/@@meta\.(.*?)@@/', [$this, 'getMetaValue'], $contents);
        $this->resetNoreplace();
        $output = $this->replace($output);

        // user input must not create, open or close <pagemod> blocks or output markers
        $output = preg_replace('/<(\/?pagemod)/i', '%%<%%$1', $output);

        // "output_overwrite" and not "output_replace": former versions treated unknown
        // parameters like output_replace as default mode, such pages keep working unchanged
        if (in_array('output_overwrite', $params, true)) {
            // the previous output is replaced, the hidden markers find it again next time
            return $block . '<pagemodout ' . $id . '>' . $output . '</pagemodout>';
        }
        if (in_array('output_after', $params, true)) {
            return $block . $output . $previous;
        }
        return $output . $fullText;
    }

    /**
     * Update the page with new content
     *
     * @param string $template page content
     * @param string $section  section id of the form
     * @return string|null modified content, null on error
     */
    protected function updatePage($template, $section)
    {
        $this->template_section_id = strtolower($section);
        return preg_replace_callback($this->getBlockPattern(), [$this, 'parsePagemod'], $template);
    }

    /**
     * Check if the page has a <pagemod> block for the section
     *
     * @param string $template page content
     * @param string $section  section id of the form
     * @return bool
     */
    protected function hasSection($template, $section)
    {
        if (!preg_match_all($this->getBlockPattern(), $template, $matches)) return false;
        return in_array(strtolower($section), array_map('strtolower', $matches[1]), true);
    }

    /**
     * Regex of a <pagemod> block, optionally followed by the output of output_overwrite
     *
     * @return string
     */
    protected function getBlockPattern()
    {
        $chars = self::SECTION_CHARS;
        return '/<pagemod ([' . $chars . ']+)(?: (.+?))?>(.*?)<\/pagemod>'
            . '(<pagemodout \1>.*?<\/pagemodout>)?/s';
    }

    /**
     * Store uploaded files of "file" fields and use their media ids as field values
     *
     * The files are stored in the namespace given in the field (default: the
     * namespace of the modified page). An existing file is not overwritten,
     * the new file gets a timestamp in its name instead.
     *
     * Former versions did not store uploads at all and used the file name as
     * value. A file in the namespace of the page keeps this value (which now
     * links to the stored file), other files get their absolute media id.
     * If a file can not be stored (e.g. no upload permission), a notice is
     * shown and the field keeps the file name, so existing forms keep working.
     *
     * @param helper_plugin_bureaucracy_field[] $fields
     * @param string $page page to modify, relative namespaces are resolved against it
     * @return void
     */
    protected function processUploads($fields, $page)
    {
        foreach ($fields as $field) {
            if (!method_exists($field, 'getFieldType') || $field->getFieldType() !== 'file') continue;

            $label = $field->getParam('label');
            $file = $field->getParam('file');
            if (!is_array($file) || empty($file['size'])) {
                $this->values[$label] = '';
                continue;
            }

            $id = $this->resolveMedia((string)$field->getParam('namespace') . ':' . $file['name'], $page);
            if (media_exists($id)) {
                $id = preg_replace('/(\.[^.:]+)?$/', '_' . date('YmdHis') . '$1', $id, 1);
            }

            $res = media_save(
                ['name' => $file['tmp_name']],
                $id,
                false,
                $this->aclcheck($id),
                defined('DOKU_UNITTEST') ? 'copy' : 'copy_uploaded_file' // no is_uploaded_file() check in tests
            );
            if (is_array($res)) {
                msg(hsc($label) . ': ' . $res[0], 2);
                continue;
            }
            $this->values[$label] = getNS($res) === getNS($page) ? noNS($res) : $res;
        }
    }

    /**
     * Returns the ACL access level of the user, or of the (virtual) 'runas' user of the bureaucracy plugin
     *
     * The inherited method reads "runas" from the configuration of this plugin,
     * but it is an option of the bureaucracy plugin, so former versions always
     * checked the user. To keep existing forms working, the higher level of
     * the user and the runas user counts.
     *
     * @param string $id page or media id
     * @return int
     */
    protected function aclcheck($id)
    {
        $auth = auth_quickaclcheck($id);
        $bureaucracy = plugin_load('syntax', 'bureaucracy');
        $runas = $bureaucracy ? trim((string)$bureaucracy->getConf('runas')) : '';
        if ($runas !== '') {
            $auth = max($auth, auth_aclcheck($id, $runas, []));
        }
        return $auth;
    }

    /**
     * Replace bureaucracy placeholders in an action argument
     *
     * @param string $argument
     * @return string
     */
    protected function replaceArgument($argument)
    {
        // only arguments with placeholders, so "%" in existing arguments is not taken as date format
        if (strpos($argument, '@') === false) return $argument;

        $this->resetNoreplace();
        $argument = $this->replace($argument);
        $this->resetNoreplace();
        return $argument;
    }

    /**
     * Let the next replace() call save the <noreplace> parts of its own input
     *
     * @return void
     */
    protected function resetNoreplace()
    {
        if (property_exists($this, 'noreplace')) $this->noreplace = null;
    }

    /**
     * Resolve the page to modify against the page which contains the form
     *
     * @param string $page page id as given in the form, "_self" for the form page
     * @return string absolute page id
     */
    protected function resolvePage($page)
    {
        global $ID;

        if ($page === '_self') return $ID;

        if (class_exists(PageResolver::class)) {
            return (new PageResolver($ID))->resolveId($page);
        }

        // DokuWiki before 2022-07-31 "Igor"
        resolve_pageid(getNS($ID), $page, $exists);
        return $page;
    }

    /**
     * Resolve a media id against the modified page
     *
     * @param string $id   media id, may be relative
     * @param string $page page id
     * @return string absolute media id
     */
    protected function resolveMedia($id, $page)
    {
        if (class_exists(MediaResolver::class)) {
            return (new MediaResolver($page))->resolveId($id);
        }

        // DokuWiki before 2022-07-31 "Igor"
        resolve_mediaid(getNS($page), $id, $exists);
        return $id;
    }

    /**
     * ACL level a user needs on the page to modify it via a form
     *
     * "auto" (default) is AUTH_READ for now and becomes AUTH_EDIT in a future release.
     *
     * @return int AUTH_READ or AUTH_EDIT
     */
    protected function getRequiredPermission()
    {
        return $this->getConf('required_permission') === 'edit' ? AUTH_EDIT : AUTH_READ;
    }

    /**
     * Log a deprecation notice when a page is modified with read permission only in mode "auto"
     *
     * Such a modification will be denied once "auto" requires edit permission. The
     * notice lets admins find the affected forms before (admin page "Logs", "deprecated").
     *
     * @param int    $auth ACL level of the user on the page
     * @param string $page modified page
     * @return void
     */
    protected function announceEditPermission($auth, $page)
    {
        global $ID;

        if ($auth >= AUTH_EDIT || !in_array($this->getConf('required_permission'), ['auto', ''], true)) return;

        $message = sprintf(
            'pagemod: page "%s" was modified with read permission only via the form on page "%s". '
            . 'A future release will require edit permission (setting required_permission = auto). '
            . 'Grant edit permission, or set required_permission = read to keep the current behaviour.',
            $page,
            $ID
        );
        if (class_exists(Logger::class)) {
            Logger::getInstance(Logger::LOG_DEPRECATED)->log($message);
        } else {
            dbglog($message); // DokuWiki before 2022-07-31 "Igor"
        }
    }
}
