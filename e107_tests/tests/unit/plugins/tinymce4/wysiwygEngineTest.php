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
 * {@see wysiwyg::renderConfig()} gives TinyMCE 4 the text tests/_data/editor/tinymce4-config/ holds, which is what it returned before the plugin had an engine preference, its plugins' scripts now addressed with the site's script cache token.
 * It gives HugeRTE the same options, less what only TinyMCE 4 can take, with the toolbar's select boxes under HugeRTE's names, what holds pasted images to TinyMCE 4's default, an Insert menu that lists e107's own item as TinyMCE 4's does, the element e107's BBcode inserts as an element it keeps and what keeps off a plugin the template did not load, and the settings e107 fixes for it.
 */
class wysiwygEngineTest extends \Test\Unit
{
	use \Test\TinyMceConfig;

	/** @var callable */
	private $restoreCorePrefs;

	/** @var callable */
	private $restoreXmlFilter;

	/** @var callable[] what puts back each tinymce4 preference {@see wysiwygEngineTest::pin()} set, the latest first */
	private $unpin = array();

	/** @var string[] options HugeRTE is not given */
	private static $leftOut = array('language', 'language_url', 'theme', 'theme_url', 'skin', 'skin_url');

	/** @var string[] plugins HugeRTE is not asked to load */
	private static $gonePlugins = array('bbcode', 'colorpicker', 'contextmenu', 'emoticons', 'fullpage', 'hr', 'imagetools', 'legacyoutput', 'noneditable', 'paste', 'print', 'spellchecker', 'tabfocus', 'textcolor', 'textpattern', 'toc');

	/** @var string[] plugins of e107's own that HugeRTE is not asked to load */
	private static $goneExternalPlugins = array('compat3x', 'example');

	/** @var array<string, string> toolbar item => what HugeRTE calls it */
	private static $toolbarItems = array(
		'styleselect'    => 'styles',
		'formatselect'   => 'blocks',
		'fontselect'     => 'fontfamily',
		'fontsizeselect' => 'fontsize',
	);

	/** @var array option => how it is rendered for HugeRTE when the template names no value for it */
	private static $defaults = array(
		'paste_data_images' => 'false',
		'menu'              => '{"insert": {"title": "Insert", "items": "image link media addcomment pageembed template inserttemplate codesample inserttable accordion | charmap emoticons hr | pagebreak nonbreaking anchor tableofcontents footnotes | mergetags | insertdatetime e107-bbcode"}}',
		'custom_elements'   => '{"x-bbcode": {"extends": "span", "attributes": ["alt"]}}',
		'table_use_colgroups' => 'false',
		'formats' => '{'
			.'"strikethrough": [{"inline": "span", "styles": {"textDecoration": "line-through"}, "exact": true}, {"inline": "strike", "remove": "all"}],'
			.' "removeformat": [{"selector": "b,strong,em,i,font,u,strike,sub,sup,dfn,code,samp,kbd,var,cite,mark,q,del,ins", "remove": "all", "split": true, "expand": false, "block_expand": true, "deep": true}, {"selector": "span", "attributes": ["style", "class"], "remove": "empty", "split": true, "expand": false, "deep": true}, {"selector": "*", "attributes": ["style", "class"], "split": false, "expand": false, "deep": true}],'
			.' "alignleft": [{"selector": "figure.image", "collapsed": false, "classes": "align-left", "ceFalseOverride": true, "preview": "font-family font-size"}, {"selector": "figure,p,h1,h2,h3,h4,h5,h6,td,th,tr,div,ul,ol,li,pre", "styles": {"textAlign": "left"}, "inherit": false, "preview": "font-family font-size"}, {"selector": "img,audio,video,table", "collapsed": false, "styles": {"float": "left"}, "preview": "font-family font-size"}, {"selector": ".mce-preview-object,[data-ephox-embed-iri]", "ceFalseOverride": true, "styles": {"float": "left"}}],'
			.' "alignright": [{"selector": "figure.image", "collapsed": false, "classes": "align-right", "ceFalseOverride": true, "preview": "font-family font-size"}, {"selector": "figure,p,h1,h2,h3,h4,h5,h6,td,th,tr,div,ul,ol,li,pre", "styles": {"textAlign": "right"}, "inherit": false, "preview": "font-family font-size"}, {"selector": "img,audio,video,table", "collapsed": false, "styles": {"float": "right"}, "preview": "font-family font-size"}, {"selector": ".mce-preview-object,[data-ephox-embed-iri]", "ceFalseOverride": true, "styles": {"float": "right"}}]'
			.'}',
		'force_hex_color' => '"rgb_only"',
		'inline_boundaries_selector' => '"a[href],code,.mce-annotation"',
		'end_container_on_empty_block' => 'false',
	);

	/** @var array[] TinyMCE 4 plugin => the options rendered for HugeRTE when the template neither loads the plugin nor names a value for them */
	private static $without = array(
		'noneditable' => array(
			'noneditable_class' => '"tinymce4-noneditable-plugin-not-loaded"',
			'editable_class'    => '"tinymce4-noneditable-plugin-not-loaded"',
		),
		'paste'       => array(
			'smart_paste'                   => 'false',
			'paste_merge_formats'           => 'false',
			'paste_remove_styles_if_webkit' => 'false',
		),
		'textpattern' => array(
			'text_patterns' => 'false',
		),
	);

	/** @var array option => how it is rendered for HugeRTE whatever the template says */
	private static $fixed = array(
		'convert_unsafe_embeds' => 'false',
		'sandbox_iframes'       => 'false',
		'xss_sanitization'      => 'true',
	);

	protected function _before()
	{
		$this->restoreXmlFilter = $this->withXmlFilter(false);

		require_once(e_PLUGIN.'tinymce4/wysiwyg_class.php');

		$this->restoreCorePrefs = $this->withCorePrefs(array('sitetheme' => basename(THEME), 'smiley_activate' => '1', 'emotepack' => 'default', 'post_script' => e_UC_NOBODY));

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
		foreach($this->unpin as $restore)
		{
			$restore();
		}

		call_user_func($this->restoreCorePrefs);

		call_user_func($this->restoreXmlFilter);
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
			strtr(file_get_contents(codecept_data_dir($fixture)), self::cacheTokened()),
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

			$this->assertNotFalse(file_put_contents(codecept_data_dir(self::fixture($template, $overridden)), strtr($this->rendered($template, $overridden), array_flip(self::cacheTokened()))));
		}
	}

	/**
	 * @return array[] the text a subclass's own {@see wysiwyg::getExternalPlugins()} returns, which TinyMCE 4 is given as it is but for the backslashes {@see wysiwyg::renderConfig()} strips from all it returns, and what {@see wysiwygEngineTest::assertHugerteIsGivenExternalPlugins()} is to find for HugeRTE
	 */
	public function externalPluginsOfASubclass()
	{
		return array(
			'a JSON object'                       => array('{"own":"/own/plugin.js","example":"/own/example.js"}', '{"own":"/own/plugin.js"}'),
			'a JSON object after a blank'         => array(' {"own":"/own/plugin.js","example":"/own/example.js"}', '{"own":"/own/plugin.js"}'),
			'not JSON'                            => array('{own: "/own/plugin.js"}', '{own: "/own/plugin.js"}'),
			'names that are numbers'              => array('{"0":"/own/zero.js","1":"/own/one.js"}', '{"0":"/own/zero.js","1":"/own/one.js"}'),
			'a letter outside ASCII'              => array('{"own":"/own/plügin.js","example":"/own/example.js"}', array('own' => '/own/plügin.js')),
			'a line separator in an address'      => array("{\"own\":\"/own/a\xE2\x80\xA8b.js\"}", array('own' => "/own/a\xE2\x80\xA8b.js")),
			'a quote in an address'               => array('{"own":"/own/a\u0022b.js","example":"/own/example.js"}', array('own' => '/own/a"b.js')),
			'an address that ends in a backslash' => array('{"own":"/own/plugins\u005c"}', array('own' => '/own/plugins\\')),
			'a number too large to write back'    => array('{"own":"/own/plugin.js","huge":1e400}', null),
			'only plugins made for TinyMCE 4'     => array('{"example":"/own/example.js","compat3x":"/own/compat3x.js"}', null),
			'a JSON object of nothing'            => array('{}', null),
			'a JSON list'                         => array('["/own/plugin.js"]', null),
			'a JSON string'                       => array('"/own/plugin.js"', null),
			'JSON null'                           => array('null', null),
		);
	}

	/**
	 * @dataProvider externalPluginsOfASubclass
	 * @param string $returned
	 * @param string|array|null $hugerte
	 */
	public function testASubclassThatOverridesGetExternalPluginsDecidesWhatIsRendered($returned, $hugerte)
	{
		$rendered = $this->initCall($this->renderedBy(self::subclassReturning($returned), 'public'));
		$this->assertSame(array('external_plugins' => stripslashes($returned)), array_intersect_key($rendered['options'], array('external_plugins' => true)));

		$this->pin('engine', 'hugerte');
		$this->assertHugerteIsGivenExternalPlugins($hugerte, $this->renderedBy(self::subclassReturning($returned), 'public'));
	}

	/**
	 * @return array[] what the root element of a theme's own template holds, and what {@see wysiwyg::getExternalPlugins()} is called with for it: the element's text, what {@see wysiwyg::filter_plugins()} makes of text in the root while the visualblocks preference is on, or null where no PHP version calls it
	 */
	public function rootsOfATemplate()
	{
		return array(
			'a line break alone'          => array("\n", null),
			'text and no element'         => array('lists paste', 'lists paste visualblocks'),
			'an external_plugins element' => array('<external_plugins>e107</external_plugins>', 'e107'),
		);
	}

	/**
	 * @dataProvider rootsOfATemplate
	 * @param string $root
	 * @param string|null $argument
	 */
	public function testEveryExternalPluginsTinyMce4IsGivenIsWhatGetExternalPluginsReturned($root, $argument)
	{
		list($wysiwyg, $rendered) = $this->renderedOfARoot($root);
		$taken = $this->keysRenderedAsExternalPlugins(PHP_VERSION_ID < 80000);
		preg_match_all('/^external_plugins: (.*?),?$/m', $rendered, $given);

		$this->assertSame(array_fill(0, $taken, $argument), $wysiwyg->asked);
		$this->assertSame(array_fill(0, $taken, $wysiwyg->externalPlugins), $given[1]);
	}

	/**
	 * @dataProvider rootsOfATemplate
	 * @param string $root
	 */
	public function testHugerteIsGivenNoOptionForTextInTheRootOfATemplate($root)
	{
		$this->pin('engine', 'hugerte');

		list($wysiwyg, $rendered) = $this->renderedOfARoot($root);
		$call = $this->initCall($rendered);
		preg_match_all('/^(?:external_plugins|\d+): (.*?),?$/m', $rendered, $given);

		$this->assertSame(array('hugerte.init', array_fill(0, $this->keysRenderedAsExternalPlugins(false), $wysiwyg->externalPlugins)), array($call['function'], $given[1]));
	}

	/**
	 * @param string $root what the root element of the theme's own public template holds
	 * @return array the subclass of {@see wysiwygEngineTest::subclassReturning()} that rendered that template, and what it rendered
	 */
	private function renderedOfARoot($root)
	{
		$wysiwyg = self::subclassReturning('{"own":"/own/plugin.js"}');

		return array($wysiwyg, $this->renderedForTheme($wysiwyg, $root));
	}

	/**
	 * @param bool $rootText whether text in the root is rendered so too, as master renders it for TinyMCE 4 before PHP 8, where its loose == has the key 0 equal that name
	 * @return int how many keys of the theme's own public template, as the loader hands it over, are rendered as `external_plugins`; blank text in the root is left out
	 */
	private function keysRenderedAsExternalPlugins($rootText)
	{
		return count(array_filter(e107::getXml()->loadXMLfile(self::themeFile('public.xml'), true), function ($value, $key) use ($rootText)
		{
			return $key === 'external_plugins' || ($rootText && $key === 0 && trim($value) !== '');
		}, ARRAY_FILTER_USE_BOTH));
	}

	/**
	 * @return array[] what a subclass's own {@see wysiwyg::getExternalPlugins()} returns for which TinyMCE 4 is given no script that runs, and what {@see wysiwygEngineTest::assertHugerteIsGivenExternalPlugins()} is to find for HugeRTE
	 */
	public function externalPluginsTinyMce4IsGivenBroken()
	{
		return array(
			'an array'                         => array(array('own' => '/own/plugin.js'), null),
			'null'                             => array(null, null),
			'an empty string'                  => array('', null),
			'a quote as JSON escapes it'       => array('{"own":"/own/a\"b.js"}', array('own' => '/own/a"b.js')),
			'backslashes as JSON escapes them' => array('{"own":"C:\\\\own\\\\"}', array('own' => 'C:\\own\\')),
		);
	}

	/**
	 * @dataProvider externalPluginsTinyMce4IsGivenBroken
	 * @param mixed $returned
	 * @param array|null $hugerte
	 */
	public function testHugerteIsGivenExternalPluginsItCanReadWhereTinyMce4IsGivenBrokenOnes($returned, $hugerte)
	{
		$this->pin('engine', 'hugerte');
		$this->assertHugerteIsGivenExternalPlugins($hugerte, $this->renderedBy(self::subclassReturning($returned), 'public'));
	}

	/**
	 * @param string|array|null $expected the text HugeRTE is to be given as `external_plugins`, or what that text is to hold when read as JSON, or null where it is to be given none
	 * @param string $rendered what {@see wysiwyg::renderConfig()} returned for HugeRTE
	 * @return void
	 */
	private function assertHugerteIsGivenExternalPlugins($expected, $rendered)
	{
		$hugerte = $this->initCall($rendered);
		$given = array_intersect_key($hugerte['options'], array('external_plugins' => true));

		if(is_array($expected))
		{
			$given = array_map(function ($text)
			{
				return json_decode($text, true);
			}, $given);
		}

		$this->assertSame('hugerte.init', $hugerte['function']);
		$this->assertSame($expected === null ? array() : array('external_plugins' => $expected), $given);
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
	 * @dataProvider templates
	 * @param string $template
	 * @param bool $overridden
	 */
	public function testHugerteIsGivenTheSameOptionsInItsOwnDialect($template, $overridden)
	{
		$tinymce = $this->initCall($this->rendered($template, $overridden));
		$this->pin('engine', 'hugerte');
		$hugerte = $this->initCall($this->rendered($template, $overridden));

		$this->assertSame(array('tinymce.init', 'hugerte.init'), array($tinymce['function'], $hugerte['function']));
		$this->assertSame($tinymce['title'], $hugerte['title']);

		$from = $tinymce['options'];
		$to = $hugerte['options'];

		$this->assertSame(array(), array_values(array_intersect(array_keys($to), self::$leftOut)), 'an option HugeRTE is not to be given');
		$this->assertSame(self::$fixed, self::sorted(array_intersect_key($to, self::$fixed)));

		$plugins = self::words($from['plugins']);
		$this->assertNotEmpty(array_intersect($plugins, self::$gonePlugins), 'the template names no plugin HugeRTE lacks, so nothing is shown');
		$this->assertSame(array_values(array_diff($plugins, self::$gonePlugins)), self::words($to['plugins']));

		$toolbars = preg_grep('/^toolbar[1-9]?$/', array_keys($from));
		$this->assertNotEmpty($toolbars);
		$named = array();

		foreach($toolbars as $toolbar)
		{
			$named = array_merge($named, self::words(str_replace('|', ' ', $from[$toolbar])));
			$this->assertSame(self::inHugerteItems(self::toolbarGroups($from[$toolbar])), self::toolbarGroups($to[$toolbar]));
		}

		$given = self::$defaults;

		foreach(array_diff_key(self::$without, array_flip($plugins)) as $off)
		{
			$given += $off;
		}

		if($overridden)
		{
			$this->assertSame(array(), array_values(array_diff(array_keys(self::$toolbarItems), $named)), 'the theme override names every select box, so each rename is shown');
			$this->assertSame(array(), array_values(array_diff(array_keys(self::$without), $plugins)), 'the theme override loads every plugin HugeRTE has made part of itself, so each is shown left on');
		}

		$this->assertSame(
			array_diff_key(json_decode($from['external_plugins'], true), array_flip(self::$goneExternalPlugins)),
			json_decode($to['external_plugins'], true)
		);

		$translated = array_flip(array_merge(self::$leftOut, array_keys(self::$fixed), $toolbars, array('plugins', 'external_plugins')));
		$this->assertSame(self::sorted(array_diff_key($from, $translated) + $given), self::sorted(array_diff_key($to, $translated)));
	}

	public function testHugerteAnswersToTheNamesCallersGiveTinyMce4WhereNoEngineHoldsThem()
	{
		$this->pin('engine', 'hugerte');
		$hugerte = $this->initCall($this->rendered('public', false));

		$this->assertSame(array(
			'if(!window.tinymce || typeof window.tinymce.init !== "function") { window.tinymce = hugerte; }',
			'if(!window.tinyMCE || typeof window.tinyMCE.init !== "function") { window.tinyMCE = hugerte; }',
		), $hugerte['statements']);
	}

	/**
	 * @return array[] what a theme's own template says, and how HugeRTE is then given the options of {@see wysiwygEngineTest::$defaults} and {@see wysiwygEngineTest::$without}
	 */
	public function templatesOfATheme()
	{
		$class = array('noneditable_class' => '"tinymce4-noneditable-plugin-not-loaded"', 'editable_class' => '"tinymce4-noneditable-plugin-not-loaded"');
		$paste = array('smart_paste' => 'false', 'paste_merge_formats' => 'false', 'paste_remove_styles_if_webkit' => 'false');
		$every = self::$defaults + array('text_patterns' => 'false') + $class + $paste;
		$patterns = '[{"start": "*", "end": "*", "format": "italic"}]';
		$each = function ($element) use ($every)
		{
			return implode('', array_map(function ($option) use ($element)
			{
				return sprintf($element, $option);
			}, array_keys($every)));
		};

		return array(
			'loads no plugin'               => array('', $every),
			'does not load textpattern'     => array('<plugins>lists paste</plugins>', array_diff_key($every, $paste)),
			'loads textpattern'             => array('<plugins>lists paste textpattern</plugins>', self::$defaults + $class),
			'loads noneditable'             => array('<plugins>lists noneditable</plugins>', array_diff_key($every, $class)),
			'loads all three'               => array('<plugins>noneditable paste textpattern</plugins>', self::$defaults),
			'names paste_data_images'       => array('<plugins>lists paste</plugins><paste_data_images>true</paste_data_images>', array('paste_data_images' => 'true', 'text_patterns' => 'false') + self::$defaults + $class),
			'names text_patterns'           => array('<plugins>lists paste</plugins><text_patterns>'.$patterns.'</text_patterns>', array('text_patterns' => $patterns) + self::$defaults + $class),
			'names one class'               => array('<noneditable_class>locked</noneditable_class>', array('noneditable_class' => '"locked"') + $every),
			'names the other class'         => array('<editable_class>open</editable_class>', array('editable_class' => '"open"') + $every),
			'names one paste option'        => array('<smart_paste>true</smart_paste>', array('smart_paste' => 'true') + $every),
			'names its own custom elements' => array('<custom_elements>~my-inline,my-block</custom_elements>', array('custom_elements' => '"~my-inline,my-block"') + $every),
			'names a menu'                  => array('<menu>{tools: {title: \'Tools\', items: \'code\'}}</menu>', array('menu' => "{tools: {title: 'Tools', items: 'code'}}") + $every),
			'names the other paste options' => array('<paste_merge_formats>true</paste_merge_formats><paste_remove_styles_if_webkit>true</paste_remove_styles_if_webkit>', array('paste_merge_formats' => 'true', 'paste_remove_styles_if_webkit' => 'true') + $every),
			'says 1 for each'               => array($each('<%1$s>1</%1$s>'), array_fill_keys(array_keys($every), '1')),
			'says 0 for each'               => array($each('<%1$s>0</%1$s>'), $every),
			'says 0 after a blank'          => array($each('<%1$s> 0</%1$s>'), $every),
			'says 0 before a blank'         => array($each('<%1$s>0 </%1$s>'), $every),
			'says 0 on a line of its own'   => array($each("<%1\$s>\n\t0\n</%1\$s>"), $every),
			'says 0.0 for each'             => array($each('<%1$s>0.0</%1$s>'), $every),
			'says 0x0 between blanks'       => array($each('<%1$s> 0x0 </%1$s>'), $every),
			'says 0X0 for each'             => array($each('<%1$s>0X0</%1$s>'), $every),
			'says 0x00 for each'            => array($each('<%1$s>0x00</%1$s>'), $every),
			'leaves each element blank'     => array($each('<%1$s> </%1$s>'), $every),
			'leaves each element empty'     => array($each('<%1$s></%1$s>'), $every),
			'closes each element at once'   => array($each('<%1$s/>'), $every),
			'gives each an attribute alone' => array($each('<%1$s note="off"/>'), $every),
			'parts the three by commas'     => array('<plugins>noneditable,paste, textpattern</plugins>', self::$defaults),
			'ends each line with a comma'   => array("<plugins>\n\tnoneditable,\n\tpaste,\n\ttextpattern\n</plugins>", self::$defaults),
			'loads the three as an array'   => array('<plugins>["noneditable", "paste", \'textpattern\']</plugins>', self::$defaults),
			'parts the three by tabs alone' => array("<plugins>noneditable\tpaste\ttextpattern</plugins>", $every),
		);
	}

	/**
	 * @dataProvider templatesOfATheme
	 * @param string $says
	 * @param array $given
	 */
	public function testHugerteIsGivenWhatTinyMce4DidWhereTheTemplateIsSilent($says, array $given)
	{
		$hugerte = $this->hugerteOfATheme($says);
		$rows = self::$defaults;

		foreach(self::$without as $off)
		{
			$rows += $off;
		}

		$this->assertSame(self::sorted($given), self::sorted(array_intersect_key($hugerte['options'], $rows)));
	}

	public function testHugerteIsGivenItsOwnInsertMenuWithE107BbcodeAtItsEnd()
	{
		$menu = json_decode($this->hugerteOfATheme('')['options']['menu'], true);

		$theme = file_get_contents(e_PLUGIN.'tinymce4/engines/hugerte/themes/silver/theme.min.js');

		$this->assertSame(1, preg_match_all('/insert:\{title:"Insert",items:"([^"]+)"\}/', $theme, $own), 'precondition: the engine\'s theme names its own Insert menu once');
		$this->assertSame(array('insert' => array('title' => 'Insert', 'items' => $own[1][0].' e107-bbcode')), $menu, 'it names no other menu, so each keeps its default');
	}

	public function testHugerteIsGivenTheElementAnE107BbcodeInsertWrapsWithItsAttribute()
	{
		$this->assertSame(
			array('x-bbcode' => array('extends' => 'span', 'attributes' => array('alt'))),
			json_decode($this->hugerteOfATheme('')['options']['custom_elements'], true)
		);
	}

	/**
	 * @return array[] what a theme's own template says, the lists among its options as HugeRTE is then given them, and its toolbar where it has one
	 */
	public function listsOfATheme()
	{
		return array(
			'plugins parted by commas'            => array('<plugins>lists,paste, hr,code</plugins>', array('plugins' => '"lists code visualblocks"')),
			'plugins a line each after a comma'   => array("<plugins>\n\tlists,\n\tpaste,\n\tcode\n</plugins>", array('plugins' => '"lists code visualblocks"')),
			'plugins as an array'                 => array('<plugins>["lists", "paste", \'code\']</plugins>', array('plugins' => '"lists code visualblocks"')),
			'plugins parted by a tab alone'       => array("<plugins>paste\tcode hr</plugins>", array('plugins' => "\"paste\tcode visualblocks\"")),
			'a toolbar item that ends in another' => array('<toolbar1>undo my.styleselect | styleselect</toolbar1>', array('toolbar1' => '"undo my.styleselect | styles"')),
			'toolbar items between commas, bars'  => array('<toolbar1>undo,styleselect|fontselect</toolbar1>', array('toolbar1' => '"undo styles|fontfamily"')),
			'a toolbar parted by commas alone'    => array('<toolbar2>undo,redo,|,styleselect, fontselect</toolbar2>', array('toolbar2' => '"undo redo | styles  fontfamily"')),
			'a toolbar as an array'               => array('', array('toolbar' => '["undo styles", \'fontfamily\']'), '["undo styleselect", \'fontselect\']'),
			'an array on a line of its own'       => array('', array('toolbar' => '["undo,styles", \'fontfamily\']'), "\n\t[\"undo,styleselect\", 'fontselect']\n"),
		);
	}

	/**
	 * @dataProvider listsOfATheme
	 * @param string $says
	 * @param array $lists
	 * @param string $toolbar
	 */
	public function testHugerteIsGivenAListAsTheEnginesReadIt($says, array $lists, $toolbar = 'false')
	{
		$hugerte = $this->hugerteOfATheme($says, $toolbar);

		$this->assertSame($lists, array_intersect_key($hugerte['options'], $lists));
	}

	public function testHugerteIsGivenNoExternalPluginsWhenNoneOfThemIsForIt()
	{
		$restore = $this->withCorePrefs(array('smiley_activate' => '0'));

		try
		{
			$hugerte = $this->hugerteOfATheme('<external_plugins>example compat3x</external_plugins>');
		}
		finally
		{
			$restore();
		}

		$this->assertArrayNotHasKey('external_plugins', $hugerte['options']);
		$this->assertSame('false', $hugerte['options']['toolbar']);
	}

	public function testHugerteIsGivenNoPluginsWhenNoneOfThemIsForIt()
	{
		$this->pin('visualblocks', 0);

		$hugerte = $this->hugerteOfATheme('<plugins>paste textcolor</plugins>');

		$this->assertArrayNotHasKey('plugins', $hugerte['options']);
	}

	/**
	 * @return array[] what a theme's own template holds as `setup`, and how it is rendered
	 */
	public function setupsOfATheme()
	{
		$function = "function(ed){ ed.addButton('x', {text: 'X', onclick: function(){}}); }";
		$lines = "function(ed)\n{\n\ted.on('init', function(){});\n}";

		return array(
			'a function'                       => array($function, $function),
			'a function over several lines'    => array($lines, $lines),
			'a function and one option more'   => array($function.', min_height: 321', $function.', min_height: 321'),
			'a name'                           => array('mySetup', '"mySetup"'),
			'what is rendered as text instead' => array('function (ed) {}', '"function (ed) {}"'),
		);
	}

	/**
	 * @dataProvider setupsOfATheme
	 * @param string $setup
	 * @param string $rendered
	 */
	public function testAThemesSetupIsRenderedAlikeAndHugerteAloneTakesItsOptionsThroughAFunction($setup, $rendered)
	{
		$says = '<setup>'.$setup.'</setup>';
		$tinymce = $this->themeCall(new wysiwyg(), $says);
		$hugerte = $this->hugerteOfATheme($says);

		$this->assertSame(array($rendered, $rendered), array($tinymce['options']['setup'], $hugerte['options']['setup']));
		$this->assertSame('', $tinymce['through']);
		$this->assertStringStartsWith('(function(options) {', $hugerte['through']);
	}

	/**
	 * @param string $says what the theme's own public template says besides its toolbar
	 * @param string $toolbar
	 * @return array {@see \Test\TinyMceConfig::themeCall()} of what HugeRTE is then given
	 */
	private function hugerteOfATheme($says, $toolbar = 'false')
	{
		$this->pin('engine', 'hugerte');

		$hugerte = $this->themeCall(new wysiwyg(), '<toolbar>'.$toolbar.'</toolbar>'.$says);
		$this->assertSame('hugerte.init', $hugerte['function']);

		return $hugerte;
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
	 * @param array $options
	 * @return array the same options in name order
	 */
	private static function sorted(array $options)
	{
		ksort($options);

		return $options;
	}

	/**
	 * @param string $rendered a quoted list of words
	 * @return string[]
	 */
	private static function words($rendered)
	{
		return preg_split('/\s+/', trim($rendered, '"'), -1, PREG_SPLIT_NO_EMPTY);
	}

	/**
	 * @param string $rendered a toolbar as rendered
	 * @return array[] the items of each group that has any
	 */
	private static function toolbarGroups($rendered)
	{
		return array_values(array_filter(array_map(array(__CLASS__, 'words'), explode('|', trim($rendered, '"')))));
	}

	/**
	 * @param array[] $groups {@see wysiwygEngineTest::toolbarGroups()} of a TinyMCE 4 toolbar
	 * @return array[] the groups HugeRTE is to be given
	 */
	private static function inHugerteItems(array $groups)
	{
		$items = self::$toolbarItems;

		return array_map(function ($group) use ($items)
		{
			return array_map(function ($item) use ($items)
			{
				return isset($items[$item]) ? $items[$item] : $item;
			}, $group);
		}, $groups);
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
		array_unshift($this->unpin, $this->withConfigPrefs(e107::getPlugConfig('tinymce4'), array($name => $value)));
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
	 * @return array<string, string> the end of a plugin's script address as tests/_data/editor/tinymce4-config/ holds it => as {@see wysiwyg::getExternalPlugins()} gives it, with the site's script cache token
	 */
	private static function cacheTokened()
	{
		return array('/plugin.js"' => '/plugin.js?'.e107::getJs()->cacheToken().'"');
	}
}
