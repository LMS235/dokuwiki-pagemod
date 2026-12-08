<?php

/**
 * DokuWiki Plugin pagemod (Syntax Component)
 *
 * Hides the <pagemod section>...</pagemod> templates from the page view.
 *
 * @license GPL 2 (http://www.gnu.org/licenses/gpl.html)
 * @author  Darren Hemphill <darren@baseline-remove-this-it.co.za>
 */

use dokuwiki\Extension\SyntaxPlugin;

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

    /** @inheritdoc */
    public function connectTo($mode)
    {
        $this->Lexer->addSpecialPattern('<pagemod \w+(?: .+?)?>.*?</pagemod>', $mode, 'plugin_pagemod');
    }

    /**
     * The template is not shown, nothing to prepare
     *
     * @inheritdoc
     */
    public function handle($match, $state, $pos, Doku_Handler $handler)
    {
        return [];
    }

    /**
     * The template is not shown
     *
     * @inheritdoc
     */
    public function render($format, Doku_Renderer $renderer, $data)
    {
        return true;
    }
}
