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

    /**
     * Compatibility: like in former versions the form succeeds and the page is unchanged
     */
    public function testMissingSection(): void
    {
        saveWikiText('target', "<pagemod s>@@Name@@</pagemod>", 'test');

        $this->assertIsString($this->runAction('x', ['target', 'other']));
        $this->assertIsString($this->runAction('x', ['target']));
        $this->assertIsString($this->runAction('x', ['target', 'not:a:word']));
        $this->assertSame("<pagemod s>@@Name@@</pagemod>", rawWiki('target'));
    }

    /**
     * Compatibility: the section argument is cleaned like in former versions
     */
    public function testSectionArgumentIsCleaned(): void
    {
        saveWikiText('target', "<pagemod my_section>@@Name@@</pagemod>", 'test');

        $this->assertIsString($this->runAction('x', ['target', 'My Section']));
        $this->assertSame("x<pagemod my_section>@@Name@@</pagemod>", rawWiki('target'));
    }

    public function testEmptySectionIsNoError(): void
    {
        saveWikiText('target', "<pagemod s></pagemod>", 'test');
        $this->assertIsString($this->runAction('x', ['target', 's']));
    }

    public function testInvalidArguments(): void
    {
        $this->assertFalse($this->runAction('x', []));
        $this->assertFalse($this->runAction('x', ['', 's']));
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

        // default "auto": read access is enough (for now)
        $this->assertIsString($this->runAction('auto', ['target', 's']));

        // explicitly read
        $conf['plugin']['pagemod']['required_permission'] = 'read';
        $this->assertIsString($this->runAction('read', ['target', 's']));

        // edit access required
        $conf['plugin']['pagemod']['required_permission'] = 'edit';
        $this->assertFalse($this->runAction('edit', ['target', 's']));
        $this->assertSame("autoread<pagemod s>@@Name@@</pagemod>", rawWiki('target'));

        // no access at all
        $conf['plugin']['pagemod']['required_permission'] = 'read';
        $AUTH_ACL = ["*\t@ALL\t" . AUTH_NONE];
        $this->assertFalse($this->runAction('none', ['target', 's']));
    }

    /**
     * Announcement: "auto" logs modifications with read permission only as deprecated
     */
    public function testAutoPermissionIsAnnounced(): void
    {
        global $conf, $AUTH_ACL;

        if (!class_exists(\dokuwiki\Logger::class)) {
            $this->markTestSkipped('Logger exists since DokuWiki 2022-07-31');
        }
        $logfile = \dokuwiki\Logger::getInstance(\dokuwiki\Logger::LOG_DEPRECATED)->getLogfile();
        $logged = function () use ($logfile) {
            return is_file($logfile) ? substr_count(file_get_contents($logfile), 'pagemod: page "target"') : 0;
        };

        saveWikiText('target', "<pagemod s>@@Name@@</pagemod>", 'test');
        $conf['useacl'] = 1;
        $before = $logged();

        // read only, mode auto: logged
        $AUTH_ACL = ["*\t@ALL\t" . AUTH_READ];
        $this->runAction('a', ['target', 's']);
        $this->assertSame($before + 1, $logged());

        // explicitly read: not logged
        $conf['plugin']['pagemod']['required_permission'] = 'read';
        $this->runAction('b', ['target', 's']);
        $this->assertSame($before + 1, $logged());

        // edit permission: not logged
        $conf['plugin']['pagemod']['required_permission'] = 'auto';
        $AUTH_ACL = ["*\t@ALL\t" . AUTH_EDIT];
        $this->runAction('c', ['target', 's']);
        $this->assertSame($before + 1, $logged());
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
     * Compatibility: former versions cleaned placeholders in the arguments instead of replacing them
     */
    public function testLegacyArgumentsWithPlaceholders(): void
    {
        saveWikiText('cst_customer', "<pagemod billable_customer>@@Name@@</pagemod>", 'test');

        $this->assertIsString($this->runAction('walmart', ['cst_@@Customer@@', 'billable_@@Customer@@']));
        $this->assertSame("walmart<pagemod billable_customer>@@Name@@</pagemod>", rawWiki('cst_customer'));

        // pages and sections of the replaced arguments are preferred
        saveWikiText('cst_walmart', "<pagemod billable_walmart>@@Name@@</pagemod>", 'test');
        $this->runAction('walmart', ['cst_@@Name@@', 'billable_@@Name@@']);
        $this->assertSame("walmart<pagemod billable_walmart>@@Name@@</pagemod>", rawWiki('cst_walmart'));
        $this->assertSame("walmart<pagemod billable_customer>@@Name@@</pagemod>", rawWiki('cst_customer'));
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
    public function testOutputOverwrite(): void
    {
        saveWikiText('target', "News:\n<pagemod news output_overwrite>**@@Name@@**</pagemod>\nEnd", 'test');

        $this->runAction('first', ['target', 'news']);
        $this->assertSame(
            "News:\n<pagemod news output_overwrite>**@@Name@@**</pagemod><pagemodout news>**first**</pagemodout>\nEnd",
            rawWiki('target')
        );

        $this->runAction('second', ['target', 'news']);
        $this->assertSame(
            "News:\n<pagemod news output_overwrite>**@@Name@@**</pagemod><pagemodout news>**second**</pagemodout>\nEnd",
            rawWiki('target')
        );

        // the markers are hidden, the output is shown
        $info = [];
        $html = p_render('xhtml', p_get_instructions(rawWiki('target')), $info);
        $this->assertStringContainsString('<strong>second</strong>', $html);
        $this->assertStringNotContainsString('first', $html);
        $this->assertStringNotContainsString('pagemod', $html);
    }

    public function testOutputOverwriteKeepsOtherSections(): void
    {
        saveWikiText(
            'target',
            "<pagemod a output_overwrite>A@@Name@@</pagemod><pagemodout a>Aold</pagemodout>"
            . "<pagemod b output_overwrite>B@@Name@@</pagemod><pagemodout b>Bold</pagemodout>",
            'test'
        );

        $this->runAction('new', ['target', 'b']);
        $this->assertSame(
            "<pagemod a output_overwrite>A@@Name@@</pagemod><pagemodout a>Aold</pagemodout>"
            . "<pagemod b output_overwrite>B@@Name@@</pagemod><pagemodout b>Bnew</pagemodout>",
            rawWiki('target')
        );
    }

    public function testUserInputCannotFakeOutputMarkers(): void
    {
        saveWikiText('target', "<pagemod s output_overwrite>@@Name@@</pagemod>", 'test');

        $this->runAction('</pagemodout>evil', ['target', 's']);
        $this->runAction('ok', ['target', 's']);
        $this->assertSame("<pagemod s output_overwrite>@@Name@@</pagemod><pagemodout s>ok</pagemodout>", rawWiki('target'));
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

        // compatibility: the user keeps the own permissions when the runas user has less
        saveWikiText('other', "<pagemod s>@@Name@@</pagemod>", 'test');
        $AUTH_ACL = ["*\t@ALL\t" . AUTH_READ, "other\trobot\t" . AUTH_NONE];
        $this->assertIsString($this->runAction('user', ['other', 's']));
        $this->assertSame("user<pagemod s>@@Name@@</pagemod>", rawWiki('other'));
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
        // compatibility: the value is the file name like before, it links to the stored file now
        $this->assertSame("{{img.png}}<pagemod s>{{@@Attachment@@}}</pagemod>", rawWiki('ns:target'));

        // an existing file is not overwritten
        $this->assertIsString($this->runWithFields([$this->createFileField()], ['ns:target', 's']));
        $this->assertMatchesRegularExpression('/^\{\{img\.png\}\}\{\{img_\d{14}\.png\}\}<pagemod /', rawWiki('ns:target'));
    }

    public function testFileUploadToOtherNamespace(): void
    {
        global $conf, $AUTH_ACL;
        $conf['useacl'] = 1;
        $AUTH_ACL = ["*\t@ALL\t" . AUTH_UPLOAD];

        saveWikiText('ns:target', "<pagemod o>{{@@Attachment@@}}</pagemod>", 'test');
        $field = $this->createFileField();
        $field->opt['namespace'] = ':uploads';

        $this->assertIsString($this->runWithFields([$field], ['ns:target', 'o']));
        $this->assertTrue(media_exists('uploads:img.png'));
        $this->assertSame("{{uploads:img.png}}<pagemod o>{{@@Attachment@@}}</pagemod>", rawWiki('ns:target'));
    }

    /**
     * Compatibility: output_replace was no mode before and works like the default mode
     */
    public function testOutputReplaceIsDefaultMode(): void
    {
        saveWikiText('target', "<pagemod s output_replace>@@Name@@</pagemod>", 'test');

        $this->runAction('a', ['target', 's']);
        $this->runAction('b', ['target', 's']);
        $this->assertSame("ab<pagemod s output_replace>@@Name@@</pagemod>", rawWiki('target'));
    }

    /**
     * Compatibility: without upload permission the form works like in former versions (file name, not stored)
     */
    public function testFileUploadWithoutPermission(): void
    {
        global $conf, $AUTH_ACL;
        $conf['useacl'] = 1;
        $AUTH_ACL = ["*\t@ALL\t" . AUTH_READ];

        saveWikiText('denied:target', "<pagemod s>{{@@Attachment@@}}</pagemod>", 'test');

        $this->assertIsString($this->runWithFields([$this->createFileField()], ['denied:target', 's']));
        $this->assertFalse(media_exists('denied:img.png'));
        $this->assertSame("{{img.png}}<pagemod s>{{@@Attachment@@}}</pagemod>", rawWiki('denied:target'));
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
        $this->runAction('x', ['new1', 's', 'createPage', 'tpl']);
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
