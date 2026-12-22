<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

namespace Test;

/**
 * Writes the site theme's own editor templates and reads what {@see \wysiwyg::renderConfig()} renders; for a test that extends {@see Unit}.
 */
trait TinyMceConfig
{
	/**
	 * @param string $name
	 * @return string the path, from the app root, of a file among the site theme's editor templates
	 */
	private static function themeFile($name)
	{
		return preg_replace('#^\./#', '', THEME).'templates/tinymce/'.$name;
	}

	/**
	 * @param \wysiwyg $wysiwyg
	 * @param string $says what the root element of the site theme's own public template, titled Bare, is to hold
	 * @return array {@see TinyMceConfig::initCall()} of what $wysiwyg renders for that template, the test having failed where another template was rendered
	 */
	private function themeCall(\wysiwyg $wysiwyg, $says)
	{
		$call = $this->initCall($this->renderedForTheme($wysiwyg, $says));
		$this->assertSame('Bare', $call['title'], 'the theme\'s own template was not the one rendered');

		return $call;
	}

	/**
	 * @param \wysiwyg $wysiwyg
	 * @param string $says what the root element of the site theme's own public template, titled Bare, is to hold
	 * @return string {@see TinyMceConfig::renderedBy()} of $wysiwyg for that template
	 */
	private function renderedForTheme(\wysiwyg $wysiwyg, $says)
	{
		$this->writeAppFile(self::themeFile('public.xml'), '<?xml version="1.0"?><tinymce name="Bare" version="4">'.$says.'</tinymce>');

		return $this->renderedBy($wysiwyg, 'public');
	}

	/**
	 * @param \wysiwyg $wysiwyg
	 * @param string $template
	 * @return string what {@see \wysiwyg::renderConfig()} returned, the test having failed where it raised anything
	 */
	private function renderedBy(\wysiwyg $wysiwyg, $template)
	{
		$raised = null;
		$rendered = '';

		try
		{
			$rendered = $wysiwyg->renderConfig($template);
		}
		catch(\Exception $raised)
		{
		}
		catch(\Throwable $raised)
		{
		}

		$this->assertSame('', $raised ? get_class($raised).': '.$raised->getMessage() : '', 'renderConfig() raised');

		return $rendered;
	}

	/**
	 * @param string $rendered what {@see \wysiwyg::renderConfig()} returned
	 * @return array 'title' of the template, the 'statements' before the call, one a line, the 'function' called, what it takes its options 'through', empty where nothing, and its 'options' as rendered, by name; the test fails where an option is rendered without a value
	 */
	private function initCall($rendered)
	{
		$this->assertSame(1, preg_match('#^\n /\* TinyMce Config: ([^\n]+) \*/\n\n((?:[^\n]*\n)*?)([\w.]+)\((?:([^\n]+)\()?\{\n(.*)\n\}(?(4)\))\);$#Ds', $rendered, $call), 'not one init call under a title');

		$options = array();

		foreach(preg_split('/,\n(?=\w+: )/', $call[5]) as $option)
		{
			$this->assertSame(1, preg_match('/^(\w+): (.+)$/Ds', $option, $named), 'an option rendered without a value: '.$option);
			$options[$named[1]] = $named[2];
		}

		return array('title' => $call[1], 'statements' => preg_split('/\n/', $call[2], -1, PREG_SPLIT_NO_EMPTY), 'function' => $call[3], 'through' => $call[4], 'options' => $options);
	}
}
