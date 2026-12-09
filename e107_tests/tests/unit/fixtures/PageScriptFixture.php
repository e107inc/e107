<?php

/**
 * A page script in miniature: it declares a class, then renders a layout that sets a style and prints the page.
 */
class PageScriptFixture
{
	/** @var string|null the style its layout set */
	public static $styleSet;
}

e107::getParser()->parseTemplate('{SETSTYLE=default}', true);
PageScriptFixture::$styleSet = e107::getRender()->getStyle();

echo 'the page';
