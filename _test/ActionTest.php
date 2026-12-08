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
}
