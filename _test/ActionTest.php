<?php

namespace dokuwiki\plugin\pagemod\test;

use DokuWikiTest;

/**
 * Tests for the pagemod action of the bureaucracy plugin
 *
 * @group plugin_pagemod
 * @group plugins
 */
class ActionTest extends DokuWikiTest
{
    protected $pluginsEnabled = ['bureaucracy', 'pagemod'];

    public function setUp(): void
    {
        global $ID, $INFO;
        parent::setUp();

        $ID = 'form';
        $INFO = ['id' => 'form', 'namespace' => '', 'client' => 'tester', 'userinfo' => []];
        saveWikiText('form', 'the form', 'test');
    }

    /**
     * Run the pagemod action with one text field "Name"
     *
     * @param string $value value of the field
     * @param array $argv action arguments
     * @return bool|string result of the action
     */
    protected function runAction($value, $argv)
    {
        /** @var \helper_plugin_bureaucracy_fieldtextbox $field */
        $field = plugin_load('helper', 'bureaucracy_fieldtextbox');
        $field->initialize(['textbox', 'Name']);
        $fields = [$field];
        $field->handle_post($value, $fields, 0, 'test');

        /** @var \helper_plugin_pagemod_pagemod $action */
        $action = plugin_load('helper', 'pagemod_pagemod');
        return $action->run($fields, 'thanks', $argv);
    }

    /**
     * Run the pagemod action with the given fields
     *
     * @param \helper_plugin_bureaucracy_field[] $fields
     * @param array $argv action arguments
     * @return bool|string result of the action
     */
    protected function runWithFields($fields, $argv)
    {
        /** @var \helper_plugin_pagemod_pagemod $action */
        $action = plugin_load('helper', 'pagemod_pagemod');
        return $action->run($fields, 'thanks', $argv);
    }

    public function testInsertBefore(): void
    {
        saveWikiText('target', "List:\n<pagemod entries>\n  * @@Name@@ by @@meta.user@@\n</pagemod>\nEnd", 'test');

        $result = $this->runAction('Alice', ['target', 'entries']);

        $this->assertIsString($result);
        $this->assertStringContainsString('location.replace(', $result);
        $this->assertSame(
            "List:\n\n  * Alice by tester\n<pagemod entries>\n  * @@Name@@ by @@meta.user@@\n</pagemod>\nEnd",
            rawWiki('target')
        );
        $changelog = new \dokuwiki\ChangeLog\PageChangeLog('target');
        $revision = $changelog->getRevisionInfo(filemtime(wikiFN('target')));
        $this->assertSame('Modified from the form at form', $revision['sum']);
    }

    public function testInsertAfterAndSectionCase(): void
    {
        saveWikiText('target', "<pagemod Log output_after>\n@@Name@@</pagemod>", 'test');

        $this->assertIsString($this->runAction('Bob', ['target', 'LOG']));
        $this->assertSame("<pagemod Log output_after>\n@@Name@@</pagemod>\nBob", rawWiki('target'));
    }

    public function testOtherSectionsAreKept(): void
    {
        $text = "<pagemod a>A @@Name@@</pagemod><pagemod b>B @@Name@@</pagemod>";
        saveWikiText('target', $text, 'test');

        $this->runAction('x', ['target', 'b']);
        $this->assertSame("<pagemod a>A @@Name@@</pagemod>B x<pagemod b>B @@Name@@</pagemod>", rawWiki('target'));
    }

    public function testSelfAndRelativePage(): void
    {
        saveWikiText('form', "<pagemod s>@@Name@@</pagemod>", 'test');
        $this->assertIsString($this->runAction('me', ['_self', 's']));
        $this->assertSame("me<pagemod s>@@Name@@</pagemod>", rawWiki('form'));

        global $ID;
        $ID = 'ns:form';
        saveWikiText('ns:target', "<pagemod s>@@Name@@</pagemod>", 'test');
        $this->assertIsString($this->runAction('rel', ['target', 's']));
        $this->assertSame("rel<pagemod s>@@Name@@</pagemod>", rawWiki('ns:target'));
    }

    public function testUserInputCannotCreateBlocks(): void
    {
        saveWikiText('target', "<pagemod s>@@Name@@</pagemod>", 'test');

        $this->runAction('<pagemod s>evil</PAGEMOD>', ['target', 's']);
        $text = rawWiki('target');
        $this->assertStringStartsWith('%%<%%pagemod s>evil%%<%%/PAGEMOD>', $text);
        $this->assertSame(1, preg_match_all('/<pagemod /', $text));
    }

    public function testMissingSection(): void
    {
        saveWikiText('target', "<pagemod s>@@Name@@</pagemod>", 'test');

        $this->assertFalse($this->runAction('x', ['target', 'other']));
        $this->assertSame("<pagemod s>@@Name@@</pagemod>", rawWiki('target'));
    }

    public function testEmptySectionIsNoError(): void
    {
        saveWikiText('target', "<pagemod s></pagemod>", 'test');
        $this->assertIsString($this->runAction('x', ['target', 's']));
    }

    public function testInvalidArguments(): void
    {
        $this->assertFalse($this->runAction('x', []));
        $this->assertFalse($this->runAction('x', ['target']));
        $this->assertFalse($this->runAction('x', ['target', 'not-a-word']));
    }

    public function testMissingPage(): void
    {
        $this->assertFalse($this->runAction('x', ['doesnotexist', 's']));
        $this->assertFalse(page_exists('doesnotexist'));
    }

    public function testRequiredPermission(): void
    {
        global $conf, $AUTH_ACL;

        saveWikiText('target', "<pagemod s>@@Name@@</pagemod>", 'test');
        $conf['useacl'] = 1;
        $AUTH_ACL = ["*\t@ALL\t" . AUTH_READ];

        // default: read access is enough
        $this->assertIsString($this->runAction('read', ['target', 's']));

        // edit access required
        $conf['plugin']['pagemod']['required_permission'] = 'edit';
        $this->assertFalse($this->runAction('edit', ['target', 's']));
        $this->assertSame("read<pagemod s>@@Name@@</pagemod>", rawWiki('target'));

        // no access at all
        $conf['plugin']['pagemod']['required_permission'] = 'read';
        $AUTH_ACL = ["*\t@ALL\t" . AUTH_NONE];
        $this->assertFalse($this->runAction('none', ['target', 's']));
    }

    public function testMetaValues(): void
    {
        /** @var \helper_plugin_pagemod_pagemod $action */
        $action = plugin_load('helper', 'pagemod_pagemod');

        $this->assertSame('tester', $action->getMetaValue(['', 'user']));
        $this->assertSame('', $action->getMetaValue(['', 'user.mail'])); // anonymous: no warning
        $this->assertSame('form', $action->getMetaValue(['', 'page.name']));
        $this->assertSame(date('Y'), $action->getMetaValue(['', 'date.format.Y']));
        $this->assertSame('', $action->getMetaValue(['', 'unknown']));
    }

    /**
     * Upstream issues #12, #20 (pull requests #28, #39): placeholders in the page and section argument
     */
    public function testPlaceholdersInArguments(): void
    {
        saveWikiText('cst_walmart', "<pagemod billable_walmart>@@Name@@</pagemod>", 'test');

        $this->assertIsString($this->runAction('walmart', ['cst_@@Name@@', 'billable_@@Name@@']));
        $this->assertSame("walmart<pagemod billable_walmart>@@Name@@</pagemod>", rawWiki('cst_walmart'));
    }

    /**
     * Upstream issue #44: section ids with a dash
     */
    public function testDashInSectionId(): void
    {
        saveWikiText('target', "<pagemod table-record output_after>|@@Name@@|</pagemod>", 'test');

        $this->assertIsString($this->runAction('x', ['target', 'table-record']));
        $this->assertSame("<pagemod table-record output_after>|@@Name@@|</pagemod>|x|", rawWiki('target'));
    }

    /**
     * Upstream issue #52 (pull request #7): stay on the form page
     */
    public function testNoRedirect(): void
    {
        saveWikiText('target', "<pagemod s>@@Name@@</pagemod>", 'test');

        $this->assertSame('thanks', $this->runAction('x', ['target', 's', 'noredirect']));
        $this->assertSame("x<pagemod s>@@Name@@</pagemod>", rawWiki('target'));
    }

    /**
     * Upstream issues #6, #14 (pull request #11): replace the previous output
     */
    public function testOutputReplace(): void
    {
        saveWikiText('target', "News:\n<pagemod news output_replace>**@@Name@@**</pagemod>\nEnd", 'test');

        $this->runAction('first', ['target', 'news']);
        $this->assertSame(
            "News:\n<pagemod news output_replace>**@@Name@@**</pagemod><pagemodout news>**first**</pagemodout>\nEnd",
            rawWiki('target')
        );

        $this->runAction('second', ['target', 'news']);
        $this->assertSame(
            "News:\n<pagemod news output_replace>**@@Name@@**</pagemod><pagemodout news>**second**</pagemodout>\nEnd",
            rawWiki('target')
        );

        // the markers are hidden, the output is shown
        $info = [];
        $html = p_render('xhtml', p_get_instructions(rawWiki('target')), $info);
        $this->assertStringContainsString('<strong>second</strong>', $html);
        $this->assertStringNotContainsString('first', $html);
        $this->assertStringNotContainsString('pagemod', $html);
    }

    public function testOutputReplaceKeepsOtherSections(): void
    {
        saveWikiText(
            'target',
            "<pagemod a output_replace>A@@Name@@</pagemod><pagemodout a>Aold</pagemodout>"
            . "<pagemod b output_replace>B@@Name@@</pagemod><pagemodout b>Bold</pagemodout>",
            'test'
        );

        $this->runAction('new', ['target', 'b']);
        $this->assertSame(
            "<pagemod a output_replace>A@@Name@@</pagemod><pagemodout a>Aold</pagemodout>"
            . "<pagemod b output_replace>B@@Name@@</pagemod><pagemodout b>Bnew</pagemodout>",
            rawWiki('target')
        );
    }

    public function testUserInputCannotFakeOutputMarkers(): void
    {
        saveWikiText('target', "<pagemod s output_replace>@@Name@@</pagemod>", 'test');

        $this->runAction('</pagemodout>evil', ['target', 's']);
        $this->runAction('ok', ['target', 's']);
        $this->assertSame("<pagemod s output_replace>@@Name@@</pagemod><pagemodout s>ok</pagemodout>", rawWiki('target'));
    }

    /**
     * Upstream issue #30: the runas option of the bureaucracy plugin
     */
    public function testRunas(): void
    {
        global $conf, $AUTH_ACL;

        saveWikiText('target', "<pagemod s>@@Name@@</pagemod>", 'test');
        $conf['useacl'] = 1;
        $AUTH_ACL = ["*\t@ALL\t" . AUTH_NONE, "target\trobot\t" . AUTH_READ];

        $this->assertFalse($this->runAction('denied', ['target', 's']));

        $conf['plugin']['bureaucracy']['runas'] = 'robot';
        $this->assertIsString($this->runAction('robot', ['target', 's']));
        $this->assertSame("robot<pagemod s>@@Name@@</pagemod>", rawWiki('target'));
    }

    /**
     * Upstream issue #31 (pull request #36): file uploads
     */
    public function testFileUpload(): void
    {
        global $conf, $AUTH_ACL;
        $conf['useacl'] = 1;
        $AUTH_ACL = ["*\t@ALL\t" . AUTH_UPLOAD];

        saveWikiText('ns:target', "<pagemod s>{{@@Attachment@@}}</pagemod>", 'test');

        $this->assertIsString($this->runWithFields([$this->createFileField()], ['ns:target', 's']));
        $this->assertTrue(media_exists('ns:img.png'));
        $this->assertSame("{{ns:img.png}}<pagemod s>{{@@Attachment@@}}</pagemod>", rawWiki('ns:target'));

        // an existing file is not overwritten
        $this->assertIsString($this->runWithFields([$this->createFileField()], ['ns:target', 's']));
        $this->assertMatchesRegularExpression('/^\{\{ns:img\.png\}\}\{\{ns:img_\d{14}\.png\}\}<pagemod /', rawWiki('ns:target'));
    }

    public function testFileUploadNeedsPermission(): void
    {
        global $conf, $AUTH_ACL;
        $conf['useacl'] = 1;
        $AUTH_ACL = ["*\t@ALL\t" . AUTH_READ];

        saveWikiText('denied:target', "<pagemod s>{{@@Attachment@@}}</pagemod>", 'test');

        $this->assertFalse($this->runWithFields([$this->createFileField()], ['denied:target', 's']));
        $this->assertFalse(media_exists('denied:img.png'));
        $this->assertSame("<pagemod s>{{@@Attachment@@}}</pagemod>", rawWiki('denied:target'));
    }

    /**
     * @return \helper_plugin_bureaucracy_fieldfile file field "Attachment" with an uploaded image
     */
    protected function createFileField()
    {
        $tmp = tempnam(sys_get_temp_dir(), 'pagemod');
        copy(mediaFN('wiki:dokuwiki-128.png'), $tmp);

        /** @var \helper_plugin_bureaucracy_fieldfile $field */
        $field = plugin_load('helper', 'bureaucracy_fieldfile');
        $field->initialize(['file', 'Attachment']);
        $field->opt['value'] = 'img.png'; // set by handle_post() from the upload
        $field->opt['file'] = [
            'name' => 'img.png',
            'type' => 'image/png',
            'tmp_name' => $tmp,
            'error' => 0,
            'size' => filesize($tmp),
        ];
        return $field;
    }

    /**
     * Upstream issue #38: yesno fields give their texts, not 1 or 0
     */
    public function testYesNoField(): void
    {
        saveWikiText('target', "<pagemod s>@@I AGREE@@</pagemod>", 'test');

        /** @var \helper_plugin_bureaucracy_fieldyesno $field */
        $field = plugin_load('helper', 'bureaucracy_fieldyesno');
        $field->initialize(['yesno', 'I AGREE', '=Agree', '!Disagree']);
        $fields = [$field];
        $field->handle_post('1', $fields, 0, 'test');

        $this->assertIsString($this->runWithFields($fields, ['target', 's']));
        $this->assertSame("Agree<pagemod s>@@I AGREE@@</pagemod>", rawWiki('target'));
    }

    /**
     * Each block keeps its own <noreplace> parts
     */
    public function testNoreplacePerBlock(): void
    {
        saveWikiText(
            'target',
            "<pagemod s>1 <noreplace>@@Name@@</noreplace></pagemod><pagemod s>2 <noreplace>keep</noreplace> @@Name@@</pagemod>",
            'test'
        );

        $this->runAction('x', ['target', 's']);
        $this->assertStringStartsWith('1 @@Name@@<pagemod s>', rawWiki('target'));
        $this->assertStringContainsString('2 keep x<pagemod s>2', rawWiki('target'));
    }

    /**
     * Upstream pull request #47: create a missing page from a template
     */
    public function testCreatePageFromTemplate(): void
    {
        saveWikiText('tpl:report', "Reports:\n<pagemod add_report output_after>\n  * @@Name@@</pagemod>", 'test');

        $result = $this->runAction('first', ['cases:@@Name@@', 'add_report', 'createPage', ':tpl:report']);
        $this->assertIsString($result);
        $this->assertSame(
            "Reports:\n<pagemod add_report output_after>\n  * @@Name@@</pagemod>\n  * first",
            rawWiki('cases:first')
        );
        $this->assertSame('Reports:', substr(rawWiki('tpl:report'), 0, 8)); // template unchanged

        // the page exists now, the template is not used again
        saveWikiText('tpl:report', "<pagemod add_report>changed</pagemod>", 'test');
        $this->runAction('first', ['cases:first', 'add_report', 'createPage', ':tpl:report']);
        $this->assertStringEndsWith("  * first\n  * first", rawWiki('cases:first'));
    }

    public function testCreatePageErrors(): void
    {
        global $conf, $AUTH_ACL;

        // template argument missing
        $this->assertFalse($this->runAction('x', ['new1', 's', 'createPage']));

        // template does not exist
        $this->assertFalse($this->runAction('x', ['new1', 's', 'createPage', 'missing']));
        $this->assertFalse(page_exists('new1'));

        // template has no block of the section: nothing is created
        saveWikiText('tpl', "<pagemod other>@@Name@@</pagemod>", 'test');
        $this->assertFalse($this->runAction('x', ['new1', 's', 'createPage', 'tpl']));
        $this->assertFalse(page_exists('new1'));

        // creating needs create permission, reading the template read permission
        saveWikiText('tpl', "<pagemod s>@@Name@@</pagemod>", 'test');
        saveWikiText('hidden:tpl', "<pagemod s>@@Name@@</pagemod>", 'test');
        $conf['useacl'] = 1;
        $AUTH_ACL = ["*\t@ALL\t" . AUTH_EDIT, "hidden:*\t@ALL\t" . AUTH_NONE];
        $this->assertFalse($this->runAction('x', ['new1', 's', 'createPage', 'tpl']));
        $this->assertFalse(page_exists('new1'));

        $AUTH_ACL = ["*\t@ALL\t" . AUTH_CREATE, "hidden:*\t@ALL\t" . AUTH_NONE];
        $this->assertFalse($this->runAction('x', ['new1', 's', 'createPage', 'hidden:tpl']));
        $this->assertFalse(page_exists('new1'));

        $this->assertIsString($this->runAction('x', ['new1', 's', 'createPage', 'tpl']));
        $this->assertSame("x<pagemod s>@@Name@@</pagemod>", rawWiki('new1'));
    }

    public function testUnknownOptionsAreIgnored(): void
    {
        saveWikiText('target', "<pagemod s>@@Name@@</pagemod>", 'test');
        $this->assertIsString($this->runAction('x', ['target', 's', 'whatever']));
    }
}
