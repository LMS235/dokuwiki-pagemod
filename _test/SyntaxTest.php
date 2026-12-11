<?php

namespace dokuwiki\plugin\pagemod\test;

use DokuWikiTest;

/**
 * Tests for hiding the <pagemod> templates
 *
 * @group plugin_pagemod
 * @group plugins
 */
class SyntaxTest extends DokuWikiTest
{
    protected $pluginsEnabled = ['pagemod'];

    public function testTemplateIsHidden(): void
    {
        $info = [];
        $html = p_render('xhtml', p_get_instructions("before\n<pagemod s output_after>\n  * @@Name@@\n</pagemod>\nafter"), $info);

        $this->assertStringContainsString('before', $html);
        $this->assertStringContainsString('after', $html);
        $this->assertStringNotContainsString('pagemod', $html);
        $this->assertStringNotContainsString('@@Name@@', $html);
    }

    public function testDashInIdAndOutputMarkersAreHidden(): void
    {
        $info = [];
        $html = p_render(
            'xhtml',
            p_get_instructions("a <pagemod my-list output_overwrite>@@x@@</pagemod><pagemodout my-list>**shown**</pagemodout> b"),
            $info
        );

        $this->assertStringContainsString('<strong>shown</strong>', $html);
        $this->assertStringNotContainsString('pagemod', $html);
        $this->assertStringNotContainsString('@@x@@', $html);
    }
}
