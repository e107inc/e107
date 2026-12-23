<?php


class wysiwygTest extends \Codeception\Test\Unit
{
	use \Test\PostClasses;


	/** @var wysiwyg */
	protected $tm;

	/** @var array|false the filter an earlier test left on the XML parser {@see wysiwyg::getConfig()} reads a template through */
	private $filterLeftOnTheSharedXmlParser;

	protected function _before()
	{

		require_once(e_PLUGIN . "tinymce4/wysiwyg_class.php");
		try
		{
			$this->tm = $this->make('wysiwyg');
		}

		catch(Exception $e)
		{
			$this->assertTrue(false, $e->getMessage());
		}

		$xml = e107::getXml();
		$this->filterLeftOnTheSharedXmlParser = $xml->filter;
		$xml->filter = false;

	}

	protected function _after()
	{
		e107::getXml()->filter = $this->filterLeftOnTheSharedXmlParser;
	}


	public function testGetEditorCSS()
	{

		$tests = array(
			'bootstrap3' => array(
				0 => '/e107_web/lib/bootstrap/3/css/bootstrap.min.css',
				1 => '/e107_web/lib/font-awesome/6/css/all.min.css',
				2 => '/e107_web/lib/font-awesome/6/css/v4-shims.min.css',
				3 => '/e107_web/lib/animate.css/animate.min.css',
				4 => '/e107_plugins/tinymce4/editor.css',
			),
			'voux'  => array (
				0 => '/e107_web/lib/bootstrap/3/css/bootstrap.min.css',
				1 => '/e107_web/lib/font-awesome/4.7.0/css/font-awesome.min.css',
				2 => '/e107_web/lib/animate.css/animate.min.css',
				3 => '/e107_plugins/tinymce4/editor.css',
			)


		);


		foreach($tests as $themedir => $expected)
		{
			$result = $this->tm->getEditorCSS($themedir);

			if(empty($expected))
			{
				var_export($result);
				continue;
			}

			$this->assertSame($expected, $result);
		}


	}
	/**
	 * Issue #5792 leg 1: the generated tinymce.init() config must set
	 * pagebreak_separator to e107's own [newpage] marker, as a quoted JS
	 * string. Without it TinyMce's pagebreak button emits its default
	 * <!-- pagebreak --> comment, which e107's pagination never parses.
	 * The value starts with "[", which convertBoolean() would otherwise emit
	 * as a bare JS array literal, so this also guards the serialisation.
	 */
	public function testRenderConfigSetsNewpagePagebreakSeparator()
	{
		$config = $this->tm->renderConfig('mainadmin');

		$this->assertStringContainsString('pagebreak_separator: "[newpage]"', $config,
			'The pagebreak button must insert e107\'s [newpage] marker as a quoted JS string.');
		$this->assertStringNotContainsString('pagebreak_separator: [newpage]', $config,
			'The separator must be a quoted string, not a bare JS array literal.');
	}

	/**
	 * A theme's own template gets the same setting for the editor's frame, where a text is only written.
	 */
	public function testRenderConfigKeepsScriptsOutOfTheEditorsFrame()
	{
		foreach(array('', '<content_security_policy>script-src *</content_security_policy>') as $element)
		{
			$rendered = $this->optionsRenderedForThemeTemplate($element);

			$this->assertSame('"script-src \'none\'"', isset($rendered['content_security_policy']) ? $rendered['content_security_policy'] : null);
		}
	}

	/**
	 * Only somebody who may post script is told what becomes of it.
	 */
	public function testRenderConfigHoldsWhatTheEditorTellsItsAuthor()
	{
		foreach(array(e_UC_PUBLIC => true, e_UC_NOBODY => false) as $class => $mayPostScript)
		{
			$rendered = $this->withPostClasses(e_UC_PUBLIC, $class, function ()
			{
				return $this->optionsRenderedForThemeTemplate('');
			});

			foreach(array('e107_not_converted', 'e107_not_read') as $option)
			{
				$text = json_decode($rendered[$option]);
				$this->assertStringContainsString('has not been saved', $text[0]);
			}

			foreach(array('e107_left_out' => '[x]', 'e107_not_kept' => '[x]', 'e107_not_saved' => '[x]', 'e107_as_source' => 'source code') as $option => $holds)
			{
				$this->assertSame($mayPostScript, isset($rendered[$option]), $option);
				$text = $mayPostScript ? json_decode($rendered[$option]) : array($holds);
				$this->assertStringContainsString($holds, $text[0]);
			}
		}
	}

	/**
	 * @return array[] what a theme's own template gives as the doctype of the editor's frame, and what TinyMCE gets
	 */
	public function doctypes()
	{
		return array(
			'plain'               => array('<!DOCTYPE html>', '<!DOCTYPE html>'),
			'for old browsers'    => array("<!doctype html SYSTEM 'about:legacy-compat'>", "<!doctype html SYSTEM 'about:legacy-compat'>"),
			'more than a doctype' => array("<!DOCTYPE html>\n<html><head><title>x</title></head><body>", '<!DOCTYPE html>'),
			'no doctype'          => array('<body>', '<!DOCTYPE html>'),
		);
	}

	/**
	 * TinyMCE writes the head of the frame, with the settings for it, after the doctype.
	 *
	 * @dataProvider doctypes
	 * @param string $given
	 * @param string $expected
	 */
	public function testRenderConfigTakesOnlyTheDoctypeOfTheEditorsFrameFromATheme($given, $expected)
	{
		$rendered = $this->optionsRenderedForThemeTemplate('<doctype>'.htmlspecialchars($given).'</doctype>');

		$this->assertSame('"'.$expected.'"', $rendered['doctype']);
	}

	/**
	 * A browser that kept a plugin's script from before an update fetches the updated one, since its address changes with the site's script cache token.
	 */
	public function testExternalPluginScriptsAreAddressedByTheSitesScriptCacheToken()
	{
		$js = e107::getJs();
		$id = $js->getCacheId();

		try
		{
			$before = json_decode($this->tm->getExternalPlugins('e107'), true)['e107'];
			$js->setCacheId($id + 1);
			$after = json_decode($this->tm->getExternalPlugins('e107'), true)['e107'];
		}
		finally
		{
			$js->setCacheId($id);
		}

		$this->assertStringStartsWith(e_PLUGIN_ABS.'tinymce4/plugins/e107/plugin.js?', $before);
		$this->assertNotSame($before, $after);
	}

	/**
	 * @return array[] an option, and an element of a theme's own template that names it and holds nothing; the XML loader hands the blank ones over as text only on PHP below 7.4, and as it does the empty ones from 7.4
	 */
	public function elementsThatHoldNothing()
	{
		$cases = array();

		foreach(array('height', 'plugins', 'external_plugins') as $option)
		{
			$cases[$option.', empty'] = array($option, '<'.$option.'></'.$option.'>');
			$cases[$option.', closed at once'] = array($option, '<'.$option.'/>');
			$cases[$option.', blank'] = array($option, '<'.$option."> \n\t</".$option.'>');
			$cases[$option.', attributes alone'] = array($option, '<'.$option.' unit="px" note="off"/>');
			$cases[$option.', attributes and a blank'] = array($option, '<'.$option.' unit="px" note="off"> </'.$option.'>');
		}

		$cases['height, attributes and a line break'] = array('height', "<height unit=\"px\">\n\t</height>");
		$cases['height, attributes and a blank CDATA'] = array('height', '<height unit="px"><![CDATA[ ]]></height>');

		return $cases;
	}

	/**
	 * @dataProvider elementsThatHoldNothing
	 * @param string $option
	 * @param string $element
	 */
	public function testRenderConfigLeavesOutAnElementThatHoldsNothing($option, $element)
	{
		$rendered = $this->optionsRenderedForThemeTemplate($element);

		$this->assertSame(
			array('menubar' => 'false', 'statusbar' => 'false'),
			array_intersect_key($rendered, array('menubar' => true, $option => true, 'statusbar' => true)),
			'The option must be left out, and the options the template names around it rendered.'
		);
		$this->assertSame($this->optionsRenderedForThemeTemplate(''), $rendered,
			'The template must be rendered as one that does not name the option.');
	}

	/**
	 * @return array[] what an element holds that must not be taken for nothing
	 */
	public function valuesThatSwitchAnOptionOff()
	{
		return array(
			'0'     => array('0'),
			'false' => array('false'),
		);
	}

	/**
	 * @dataProvider valuesThatSwitchAnOptionOff
	 * @param string $value
	 */
	public function testRenderConfigKeepsAnElementThatHoldsZeroOrFalse($value)
	{
		$rendered = $this->optionsRenderedForThemeTemplate('<height>'.$value.'</height>');

		$this->assertSame(
			array('menubar' => 'false', 'height' => $value, 'statusbar' => 'false'),
			array_intersect_key($rendered, array('menubar' => true, 'height' => true, 'statusbar' => true))
		);
	}

	/**
	 * Can fail only on PHP below 7.4: from 7.4 the XML loader hands no such text over, and this passes without the rule.
	 */
	public function testRenderConfigLeavesOutBlankTextThatIsAllTheTemplateHolds()
	{
		$this->assertSame($this->optionsRenderedForRoot(''), $this->optionsRenderedForRoot("\n"));
	}

	/**
	 * @param string $elements what the site theme's own template says between two options that have a value
	 * @return array the options of the one call {@see wysiwyg::renderConfig()} returns for it, as rendered, by name
	 */
	private function optionsRenderedForThemeTemplate($elements)
	{
		return $this->optionsRenderedForRoot('<menubar>false</menubar>'.$elements.'<statusbar>false</statusbar>');
	}

	/**
	 * @param string $root all that the root of the site theme's own template holds
	 * @return array the options of the one call {@see wysiwyg::renderConfig()} returns for it, as rendered, by name
	 */
	private function optionsRenderedForRoot($root)
	{
		$this->getModule('\Helper\Unit')->writeAppFile(preg_replace('#^\./#', '', THEME).'templates/tinymce/public.xml',
			'<?xml version="1.0"?><tinymce name="Bare" version="4">'.$root.'</tinymce>');

		$raised = null;

		try
		{
			$rendered = $this->tm->renderConfig('public');
		}
		catch(\Exception $raised)
		{
		}
		catch(\Throwable $raised)
		{
		}

		$this->assertSame('', $raised ? get_class($raised).': '.$raised->getMessage() : '', 'Rendering the theme\'s template must raise nothing.');
		$this->assertSame(1, preg_match('#^\n /\* TinyMce Config: Bare \*/\n\n[\w.]+\(\{\n(.*)\n\}\);$#Ds', $rendered, $call),
			'What is rendered for the theme\'s template must be one call under its title.');

		$options = array();

		foreach(preg_split('/,\n(?=\w+: )/', $call[1]) as $option)
		{
			$this->assertSame(1, preg_match('/^(\w+): (.+)$/Ds', $option, $named), 'Every option must be rendered with a value: '.$option);
			$options[$named[1]] = $named[2];
		}

		return $options;
	}

}
