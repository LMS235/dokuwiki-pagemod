<?php

/**
 * Simple page modifying action for the bureaucracy plugin
 *
 * Form syntax: action pagemod <page> <section>
 *
 * Inserts the content of every <pagemod section>...</pagemod> block of the
 * target page before (or with "output_after" after) the block, with the
 * bureaucracy and @@meta.*@@ placeholders replaced.
 *
 * @license GPL 2 (http://www.gnu.org/licenses/gpl.html)
 * @author  Darren Hemphill <darren@baseline-remove-this-it.co.za>
 */

use dokuwiki\File\PageResolver;

class helper_plugin_pagemod_pagemod extends helper_plugin_bureaucracy_action
{
    /** @var string section id of the form (lower case) */
    protected $template_section_id = '';

    /** @var int number of blocks of the section found in the page */
    protected $sections_found = 0;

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

        // handle arguments
        $page = trim((string)array_shift($argv));
        $section = strtolower(trim((string)array_shift($argv)));
        if ($page === '' || !preg_match('/^\w+$/', $section)) {
            msg($this->getLang('e_arguments'), -1);
            return false;
        }
        $page = $this->resolvePage($page);

        // check auth
        //
        // By default READ access to the page is enough to modify it via this method. This allows
        // admins to let people modify a page only via a certain form. To protect a page from being
        // modified via any form, deny access to the form pages or set "required_permission" to "edit".
        if ($this->aclcheck($page) < $this->getRequiredPermission()) {
            msg($this->getLang('e_denied'), -1);
            return false;
        }

        // checked after the ACL, so the existence of hidden pages is not revealed
        if (!page_exists($page)) {
            msg(sprintf($this->getLang('e_pagenotexists'), html_wikilink($page)), -1);
            return false;
        }

        // read, modify and save the page in one step, concurrent submissions must not get lost
        // (io_saveFile() locks the page file itself, so a different lock name is needed)
        $lock = wikiFN($page) . '.pagemod';
        io_lock($lock);
        try {
            $template = rawWiki($page);
            if ($template === '') {
                msg(sprintf($this->getLang('e_template'), hsc($page)), -1);
                return false;
            }

            // do the replacements
            $modified = $this->updatePage($template, $section);
            if ($modified === null) {
                msg(sprintf($this->getLang('e_failedtoparse'), hsc($page)), -1);
                return false;
            }
            if ($this->sections_found === 0) {
                msg(sprintf($this->getLang('e_nosection'), hsc($section), hsc($page)), -1);
                return false;
            }

            saveWikiText($page, $modified, sprintf($this->getLang('summary'), $ID));
        } finally {
            io_unlock($lock);
        }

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
     * (callback) Build replacement that is inserted before or after a <pagemod> block
     *
     * @param string[] $matches full block, section id, parameters, content
     * @return string
     */
    public function parsePagemod($matches)
    {
        [$fullText, $id, $params, $contents] = $matches + ['', '', '', ''];

        // only blocks of the submitted form are changed (allows several forms to update a page)
        if (strtolower($id) !== $this->template_section_id) {
            return $fullText;
        }
        $this->sections_found++;

        $params = array_map('trim', explode(',', $params));
        $outputBefore = !in_array('output_after', $params, true);

        // replace meta variables, then bureaucracy variables
        $output = preg_replace_callback('/@@meta\.(.*?)@@/', [$this, 'getMetaValue'], $contents);
        $output = $this->replace($output);

        // user input must not create, open or close <pagemod> blocks
        $output = preg_replace('/<(\/?pagemod)/i', '%%<%%$1', $output);

        return $outputBefore ? $output . $fullText : $fullText . $output;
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
        $this->sections_found = 0;
        return preg_replace_callback(
            '/<pagemod (\w+)(?: (.+?))?>(.*?)<\/pagemod>/s',
            [$this, 'parsePagemod'],
            $template
        );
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
     * ACL level a user needs on the page to modify it via a form
     *
     * @return int AUTH_READ or AUTH_EDIT
     */
    protected function getRequiredPermission()
    {
        return $this->getConf('required_permission') === 'edit' ? AUTH_EDIT : AUTH_READ;
    }
}
