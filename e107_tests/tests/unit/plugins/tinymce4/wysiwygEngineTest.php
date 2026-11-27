<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

/**
 * @group plugins
 *
 * {@see wysiwyg::renderConfig()} gives TinyMCE 4 the text tests/_data/editor/tinymce4-config/ holds, which is what it returned before the plugin had an engine preference.
 */
class wysiwygEngineTest extends \Test\Unit
{
	/** @var callable */
	private $restoreCorePrefs;

	/** @var array tinymce4 preference => the value {@see wysiwygEngineTest::pin()} found */
	private $found = array();

	protected function _before()
	{
		require_once(e_PLUGIN.'tinymce4/wysiwyg_class.php');

		$this->restoreCorePrefs = $this->withCorePrefs(array('sitetheme' => basename(THEME), 'smiley_activate' => '1', 'emotepack' => 'default'));

		$this->pin('paste_as_text', 1);
		$this->pin('browser_spellcheck', 1);
		$this->pin('visualblocks', 1);
		$this->pin('code_highlight_class', 'prettyprint linenums');
		$this->pin('use_theme_style', 0);
		$this->pin('engine', null);

		$this->writeAppFile(self::themeFile('snippets/snippet.htm'), "<!--\nTitle: Fixture snippet\nInfo: The one snippet these tests offer\n -->\n<p>snippet</p>\n");
	}

	protected function _after()
	{
		foreach($this->found as $name => $value)
		{
			self::putCorePref(e107::getPlugConfig('tinymce4'), $name, $value);
		}

		call_user_func($this->restoreCorePrefs);
	}

	/**
	 * @return array
	 */
	public function templates()
	{
		return array(
			'mainadmin'      => array('mainadmin', false),
			'admin'          => array('admin', false),
			'member'         => array('member', false),
			'public'         => array('public', false),
			'theme override' => array('member', true),
		);
	}

	/**
	 * @return array
	 */
	public function enginesThatAreTinyMce4()
	{
		$engines = array(
			'no preference' => null,
			'default'       => '',
			'by name'       => 'tinymce4',
			'unknown'       => 'tinymce5',
			'other case'    => 'HugeRTE',
			'padded'        => ' hugerte',
			'not a string'  => array('hugerte'),
		);
		$cases = array();

		foreach($this->templates() as $template => $case)
		{
			foreach($engines as $engine => $stored)
			{
				$cases[$template.', '.$engine] = array_merge($case, array($stored));
			}
		}

		return $cases;
	}

	/**
	 * @dataProvider enginesThatAreTinyMce4
	 * @param string $template
	 * @param bool $overridden
	 * @param mixed $engine
	 */
	public function testTinyMce4IsGivenTheTextItWasGivenBeforeThereWereEngines($template, $overridden, $engine)
	{
		$this->pin('engine', $engine);
		$fixture = self::fixture($template, $overridden);

		$this->assertSame(
			file_get_contents(codecept_data_dir($fixture)),
			$this->rendered($template, $overridden),
			'TinyMCE 4 is no longer given what tests/_data/'.$fixture.' holds. If its configuration was changed on purpose, rewrite the file with testRefreshTinyMce4Fixtures() of this class, run with E107_REFRESH_TINYMCE4_FIXTURES=1 as its docblock shows.'
		);
	}

	/**
	 * Rewrites tests/_data/editor/tinymce4-config/*.js with what {@see wysiwyg::renderConfig()} returns now, for a change that was meant to alter what TinyMCE 4 is given.
	 * Skipped unless asked for, and run in the tree itself, as `e107-tests run` keeps what a test writes in a sandbox; `e107-tests clean` then removes the site the run installed:
	 *
	 *   e107_tests/bin/e107-tests exec sh -c 'cd e107_tests && E107_REFRESH_TINYMCE4_FIXTURES=1 php -d register_argc_argv=1 vendor/bin/codecept run unit plugins/tinymce4/wysiwygEngineTest:testRefreshTinyMce4Fixtures'
	 */
	public function testRefreshTinyMce4Fixtures()
	{
		if(!getenv('E107_REFRESH_TINYMCE4_FIXTURES'))
		{
			$this->markTestSkipped('Set E107_REFRESH_TINYMCE4_FIXTURES=1 to rewrite tests/_data/editor/tinymce4-config/*.js with what wysiwyg::renderConfig() returns now.');
		}

		foreach($this->templates() as $case)
		{
			list($template, $overridden) = $case;

			$this->assertNotFalse(file_put_contents(codecept_data_dir(self::fixture($template, $overridden)), $this->rendered($template, $overridden)));
		}
	}

	/**
	 * @return array[] the text a subclass's own {@see wysiwyg::getExternalPlugins()} returns, which TinyMCE 4 is given as it is but for the backslashes {@see wysiwyg::renderConfig()} strips from all it returns
	 */
	public function externalPluginsOfASubclass()
	{
		return array(
			'a JSON object'                       => array('{"own":"/own/plugin.js","example":"/own/example.js"}'),
			'a JSON object after a blank'         => array(' {"own":"/own/plugin.js","example":"/own/example.js"}'),
			'not JSON'                            => array('{own: "/own/plugin.js"}'),
			'names that are numbers'              => array('{"0":"/own/zero.js","1":"/own/one.js"}'),
			'a letter outside ASCII'              => array('{"own":"/own/plügin.js","example":"/own/example.js"}'),
			'a line separator in an address'      => array("{\"own\":\"/own/a\xE2\x80\xA8b.js\"}"),
			'a quote in an address'               => array('{"own":"/own/a\u0022b.js","example":"/own/example.js"}'),
			'an address that ends in a backslash' => array('{"own":"/own/plugins\u005c"}'),
			'a number too large to write back'    => array('{"own":"/own/plugin.js","huge":1e400}'),
			'only plugins made for TinyMCE 4'     => array('{"example":"/own/example.js","compat3x":"/own/compat3x.js"}'),
			'a JSON object of nothing'            => array('{}'),
			'a JSON list'                         => array('["/own/plugin.js"]'),
			'a JSON string'                       => array('"/own/plugin.js"'),
			'JSON null'                           => array('null'),
		);
	}

	/**
	 * @dataProvider externalPluginsOfASubclass
	 * @param string $returned
	 */
	public function testASubclassThatOverridesGetExternalPluginsDecidesWhatIsRendered($returned)
	{
		$rendered = $this->initCall($this->renderedBy(self::subclassReturning($returned), 'public'));
		$this->assertSame(array('external_plugins' => stripslashes($returned)), array_intersect_key($rendered['options'], array('external_plugins' => true)));
	}

	/**
	 * @return array[] what the root element of a theme's own template holds
	 */
	public function rootsOfATemplate()
	{
		return array(
			'a line break alone'          => array("\n"),
			'text and no element'         => array('lists paste'),
			'an external_plugins element' => array('<external_plugins>e107</external_plugins>'),
		);
	}

	/**
	 * @dataProvider rootsOfATemplate
	 * @param string $root
	 */
	public function testEveryExternalPluginsTinyMce4IsGivenIsWhatGetExternalPluginsReturned($root)
	{
		$wysiwyg = self::subclassReturning('{"own":"/own/plugin.js"}');
		$this->writeAppFile(self::themeFile('public.xml'), '<?xml version="1.0"?><tinymce name="Bare" version="4">'.$root.'</tinymce>');

		preg_match_all('/^external_plugins: (.*?),?$/m', $this->renderedBy($wysiwyg, 'public'), $given);

		$this->assertSame(array_fill(0, count($wysiwyg->asked), '{"own":"/own/plugin.js"}'), $given[1]);
	}

	/**
	 * @param mixed $returned
	 * @return WysiwygWithItsOwnExternalPlugins a subclass whose own {@see wysiwyg::getExternalPlugins()} returns that
	 */
	private static function subclassReturning($returned)
	{
		require_once(__DIR__.'/../../fixtures/WysiwygWithItsOwnExternalPlugins.php');

		$wysiwyg = new WysiwygWithItsOwnExternalPlugins();
		$wysiwyg->externalPlugins = $returned;

		return $wysiwyg;
	}

	/**
	 * @param string $template
	 * @param bool $overridden whether the theme carries its own template of that name
	 * @return string
	 */
	private function rendered($template, $overridden)
	{
		if($overridden)
		{
			$this->writeAppFile(self::themeFile($template.'.xml'), file_get_contents(codecept_data_dir('editor/tinymce4-config/theme-override.xml')));
		}

		return $this->renderedBy(new wysiwyg(), $template);
	}

	/**
	 * @param wysiwyg $wysiwyg
	 * @param string $template
	 * @return string what {@see wysiwyg::renderConfig()} returned, the test having failed where it raised anything
	 */
	private function renderedBy(wysiwyg $wysiwyg, $template)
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
	 * @param string $rendered what {@see wysiwyg::renderConfig()} returned
	 * @return array 'title' of the template, 'function' called, and its 'options' as rendered, by name
	 */
	private function initCall($rendered)
	{
		$this->assertSame(1, preg_match('#^\n /\* TinyMce Config: ([^\n]+) \*/\n\n([\w.]+)\(\{\n(.*)\n\}\);$#Ds', $rendered, $call), 'not one init call under a title');

		$options = array();

		foreach(preg_split('/,\n(?=\w+: )/', $call[3]) as $option)
		{
			list($name, $value) = explode(': ', $option, 2);
			$options[$name] = $value;
		}

		return array('title' => $call[1], 'function' => $call[2], 'options' => $options);
	}

	/**
	 * Holds one tinymce4 preference in memory until the test ends, a null value removing it.
	 *
	 * @param string $name
	 * @param mixed $value
	 * @return void
	 */
	private function pin($name, $value)
	{
		$config = e107::getPlugConfig('tinymce4');

		if(!array_key_exists($name, $this->found))
		{
			$this->found[$name] = $config->get($name);
		}

		self::putCorePref($config, $name, $value);
	}

	/**
	 * @param string $template
	 * @param bool $overridden
	 * @return string the file, under tests/_data/, that holds what TinyMCE 4 is given for this case
	 */
	private static function fixture($template, $overridden)
	{
		return 'editor/tinymce4-config/'.($overridden ? 'theme-override' : $template).'.js';
	}

	/**
	 * @param string $name
	 * @return string the path, from the app root, of a file among the site theme's editor templates
	 */
	private static function themeFile($name)
	{
		return preg_replace('#^\./#', '', THEME).'templates/tinymce/'.$name;
	}
}
