<?php

/**
 * DokuWiki Plugin pagemod (Syntax Component)
 *
 * Hides the <pagemod section>...</pagemod> templates and the markers of
 * output_overwrite (<pagemodout section>, </pagemodout>) from the page view.
 *
 * @license GPL 2 (http://www.gnu.org/licenses/gpl.html)
 * @author  Darren Hemphill <darren@baseline-remove-this-it.co.za>
 */

use dokuwiki\Extension\SyntaxPlugin;
use dokuwiki\Parsing\Handler;

class syntax_plugin_pagemod extends SyntaxPlugin
{
    /** @inheritdoc */
    public function getType()
    {
        return 'substition';
    }

    /** @inheritdoc */
    public function getSort()
    {
        return 321;
    }

    /**
     * Matches the templates and the hidden markers around the output of output_overwrite
     *
     * @inheritdoc
     */
    public function connectTo($mode)
    {
        $this->Lexer->addSpecialPattern('<pagemod [\w-]+(?: .+?)?>.*?</pagemod>', $mode, 'plugin_pagemod');
        $this->Lexer->addSpecialPattern('<pagemodout [\w-]+>', $mode, 'plugin_pagemod');
        $this->Lexer->addSpecialPattern('</pagemodout>', $mode, 'plugin_pagemod');
    }

    /**
     * Templates and markers are not shown, nothing to prepare
     *
     * @inheritdoc
     */
    public function handle($match, $state, $pos, Handler $handler)
    {
        return [];
    }

    /**
     * Templates and markers are not shown
     *
     * @inheritdoc
     */
    public function render($format, Doku_Renderer $renderer, $data)
    {
        return true;
    }
}
