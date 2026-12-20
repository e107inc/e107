<?php


class e_pluginbuilderTest extends \Codeception\Test\Unit
{
	use \Test\HtmlAttributes;

	/** @var e_pluginbuilder */
	protected $pb;

	protected $posted;

	protected function _before()
	{
		require_once(e_HANDLER."e_pluginbuilder_class.php");
		try
		{
			$this->pb = $this->make('e_pluginbuilder');
		}

		catch(Exception $e)
		{
			$this->fail($e->getMessage());
		}

		$this->posted = array (
		  'xml' => 
		  array (
		    'main-name' => 'Test',
		    'main-lang' => '',
		    'main-version' => '1.0',
		    'main-date' => '2022-12-12',
		    'main-compatibility' => '2.0',
		    'author-name' => 'admin',
		    'author-url' => 'https://e107.org',
		    'summary-summary' => 'Test Plugin Creation',
		    'description-description' => 'Example of a plugin description',
		    'keywords-one' => 'generic',
		    'keywords-two' => 'test',
		    'keywords-three' => 'unit',
		    'category-category' => 'content',
		    'copyright-copyright' => 'copyright info',
		  ),
		  'example_ui' => 
		  array (
		    'pluginName' => 'ExamplePlugin',
		    'table' => 'example',
		    'mode' => 'main',
		    'fields' => 
		    array (
		      'checkboxes' => 
		      array (
		        'title' => '',
		        'type' => '',
		        'data' => '',
		        'width' => '5%',
		        'thclass' => 'center',
		        'forced' => 'value',
		        'class' => 'center',
		        'toggle' => 'e-multiselect',
		        'fieldpref' => 'value',
		      ),
		      'example_id' => 
		      array (
		        'title' => 'LAN_ID',
		        'type'  => 'number',
		        'data' => 'int',
		        'width' => '5%',
		        'help' => '',
		        'readParms' => '',
		        'writeParms' => '',
		        'class' => 'left',
		        'thclass' => 'left',
		      ),
		      'example_icon' => 
		      array (
		        'title' => 'LAN_ICON',
		        'type' => 'icon',
		        'data' => 'safestr',
		        'width' => 'auto',
		        'help' => '',
		        'readParms' => '',
		        'writeParms' => '',
		        'class' => 'left',
		        'thclass' => 'left',
		      ),
		      'example_type' => 
		      array (
		        'title' => 'LAN_TYPE',
		        'type' => 'dropdown',
		        'data' => 'safestr',
		        'width' => 'auto',
		        'batch' => '1',
		        'filter' => '1',
		        'inline' => '1',
		        'fieldpref' => '1',
		        'help' => '',
		        'readParms' => '',
		        'writeParms' => '',
		        'class' => 'left',
		        'thclass' => 'left',
		      ),
		      'example_name' => 
		      array (
		        'title' => 'LAN_TITLE',
		        'type' => 'text',
		        'data' => 'safestr',
		        'width' => 'auto',
		        'inline' => '1',
		        'fieldpref' => '1',
		        'help' => '',
		        'readParms' => '',
		        'writeParms' => '',
		        'class' => 'left',
		        'thclass' => 'left',
		      ),
		      'example_folder' => 
		      array (
		        'title' => 'Folder',
		        'type' => 'method',
		        'data' => 'safestr',
		        'width' => 'auto',
		        'help' => '',
		        'readParms' => '',
		        'writeParms' => '',
		        'class' => 'left',
		        'thclass' => 'left',
		      ),
		      'example_version' => 
		      array (
		        'title' => 'Version',
		        'type' => 'text',
		        'data' => 'safestr',
		        'width' => 'auto',
		        'readonly' => '1',
		        'help' => '',
		        'readParms' => '',
		        'writeParms' => '',
		        'class' => 'left',
		        'thclass' => 'left',
		      ),
		      'example_author' => 
		      array (
		        'title' => 'LAN_AUTHOR',
		        'type' => 'text',
		        'data' => 'safestr',
		        'width' => 'auto',
		        'help' => '',
		        'readParms' => '',
		        'writeParms' => '',
		        'class' => 'left',
		        'thclass' => 'left',
		      ),
		      'example_authorURL' => 
		      array (
		        'title' => 'AuthorURL',
		        'type' => 'text',
		        'data' => 'safestr',
		        'width' => 'auto',
		        'help' => '',
		        'readParms' => '',
		        'writeParms' => '',
		        'class' => 'left',
		        'thclass' => 'left',
		      ),
		      'example_date' => 
		      array (
		        'title' => 'LAN_DATESTAMP',
		        'type' => 'datestamp',
		        'data' => 'int',
		        'width' => 'auto',
		        'filter' => '1',
		        'fieldpref' => '1',
		        'help' => '',
		        'readParms' => '',
		        'writeParms' => '',
		        'class' => 'left',
		        'thclass' => 'left',
		      ),
		      'example_compatibility' => 
		      array (
		        'title' => 'Compatibility',
		        'type' => 'text',
		        'data' => 'safestr',
		        'width' => 'auto',
		        'help' => '',
		        'readParms' => '',
		        'writeParms' => '',
		        'class' => 'left',
		        'thclass' => 'left',
		      ),
		      'example_url' => 
		      array (
		        'title' => 'LAN_URL',
		        'type' => 'url',
		        'data' => 'safestr',
		        'width' => 'auto',
		        'inline' => '1',
		        'help' => '',
		        'readParms' => '',
		        'writeParms' => '',
		        'class' => 'left',
		        'thclass' => 'left',
		      ),
		      'example_media' => 
		      array (
		        'title' => 'Media',
		        'type' => 'image',
		        'data' => 'str',
		        'width' => 'auto',
		        'help' => '',
		        'readParms' => '',
		        'writeParms' => '',
		        'class' => 'left',
		        'thclass' => 'left',
		      ),
		      'example_class' => 
		      array (
		        'title' => 'LAN_USERCLASS',
		        'type' => 'userclass',
		        'data' => 'int',
		        'width' => 'auto',
		        'batch' => '1',
		        'filter' => '1',
		        'inline' => '1',
		        'fieldpref' => '1',
		        'help' => '',
		        'readParms' => '',
		        'writeParms' => '',
		        'class' => 'left',
		        'thclass' => 'left',
		      ),
		      'options' => 
		      array (
		        'title' => 'LAN_OPTIONS',
		        'type' => '',
		        'data' => '',
		        'width' => '10%',
		        'thclass' => 'center last',
		        'class' => 'center last',
		        'forced' => 'value',
		        'fieldpref' => 'value',
		      ),
		    ),
		    'pid' => 'example_id',
		  ),
		  'pluginPrefs' => 
		  array (
		    0 => 
		    array (
		      'index' => 'active',
		      'value' => '1',
		      'type' => 'boolean',
		      'help' => 'A help tip',
		    ),
		    1 => 
		    array (
		      'index' => '',
		      'value' => '',
		      'type' => '',
		      'help' => '',
		    ),
		    2 => 
		    array (
		      'index' => '',
		      'value' => '',
		      'type' => '',
		      'help' => '',
		    ),
		    3 => 
		    array (
		      'index' => '',
		      'value' => '',
		      'type' => '',
		      'help' => '',
		    ),
		    4 => 
		    array (
		      'index' => '',
		      'value' => '',
		      'type' => '',
		      'help' => '',
		    ),
		    5 => 
		    array (
		      'index' => '',
		      'value' => '',
		      'type' => '',
		      'help' => '',
		    ),
		    6 => 
		    array (
		      'index' => '',
		      'value' => '',
		      'type' => '',
		      'help' => '',
		    ),
		    7 => 
		    array (
		      'index' => '',
		      'value' => '',
		      'type' => '',
		      'help' => '',
		    ),
		    8 => 
		    array (
		      'index' => '',
		      'value' => '',
		      'type' => '',
		      'help' => '',
		    ),
		    9 => 
		    array (
		      'index' => '',
		      'value' => '',
		      'type' => '',
		      'help' => '',
		    ),
		  ),
		  'newplugin' => 'example',
		  'step' => '4',
		);	

	}

	/**
	 * Lint a generated fragment and hand back the exit status.
	 *
	 * @param string $code generated PHP, without its opening tag
	 * @return int 0 when the fragment is valid PHP
	 */
	protected function lintGenerated($code)
	{
		$disabled = array_map('trim', explode(',', (string) ini_get('disable_functions')));

		if(in_array('exec', $disabled, true))
		{
			$this->markTestSkipped('exec() is disabled here, so the generated code cannot be linted.');
		}

		$file = tempnam(sys_get_temp_dir(), 'e107pb');
		file_put_contents($file, "<?php\n".$code);

		$output = array();
		$status = 0;
		exec('php -l '.escapeshellarg($file).' 2>&1', $output, $status);
		unlink($file);

		return $status;
	}

	/**
	 * The wizard writes PHP source, and the table name lands in bare `class X`
	 * position where no quote is needed to break out. PHP mangles space, dot and
	 * `[` in a top-level POST key and nothing else, so a payload that avoids
	 * those three characters arrives intact.
	 */
	public function testBuildAdminUIRefusesAHostileTableName()
	{
		$posted = $this->posted;
		$posted['X{}echo"INJECTED_TABLE";class Y'] = $posted['example_ui'];

		$result = $this->pb->buildAdminUI($posted, 'pluginfolder', 'PluginTitle');

		$this->assertStringNotContainsString('INJECTED_TABLE', $result,
			'A table name that is not an identifier reached the generated class declaration.');
		$this->assertSame(0, $this->lintGenerated($result),
			'The generated admin page is not valid PHP.');
	}

	/**
	 * Field names are nested POST keys, which PHP does not mangle at all: they
	 * arrive byte for byte, quotes included. This one lands inside the
	 * single-quoted key of the generated $fields array.
	 */
	public function testBuildAdminUIRefusesAHostileFieldName()
	{
		$posted = $this->posted;
		$posted['example_ui']['fields']["x'=>1);echo\"INJECTED_FIELD\";\$z=array('y"]
			= $posted['example_ui']['fields']['example_id'];

		$result = $this->pb->buildAdminUI($posted, 'pluginfolder', 'PluginTitle');

		$this->assertStringNotContainsString('INJECTED_FIELD', $result,
			'A field name that is not an identifier reached the generated $fields array.');
		$this->assertSame(0, $this->lintGenerated($result),
			'The generated admin page is not valid PHP.');
	}

	/**
	 * filter() is htmlspecialchars(strip_tags()), which neutralises the quote
	 * but leaves the backslash alone, so a value ending in one escapes the
	 * closing quote of the literal it was placed in.
	 */
	public function testBuildAdminUIEscapesAValueEndingInABackslash()
	{
		$result = $this->pb->buildAdminUI($this->posted, 'pluginfolder', 'PluginTitle\\');

		$this->assertSame(0, $this->lintGenerated($result),
			'A plugin title ending in a backslash broke out of its string literal.');
	}

	/**
	 * The shortcode batch is the one generated file that is loaded on the front
	 * end rather than behind the admin gate, and the field name is written into
	 * it as a method name.
	 */
	public function testBuildShortcodesFileRefusesAHostileFieldName()
	{
		$_POST['bullets_ui']['fields'] = array(
			'legitimate_field' => array('title' => 'Legit'),
			'x(){}}echo"INJECTED_SC";class Z{public function w' => array('title' => 'Bad'),
		);

		// The plugin name becomes part of a class name, so it has to be one.
		$name = 'e107pbtest'.bin2hex(random_bytes(4));
		$dir  = e_PLUGIN.$name;
		mkdir($dir);

		try
		{
			$this->pb->pluginName = $name;

			$build = new \e107\Reflection\ReflectionMethod('e_pluginbuilder', 'buildShortcodesFile');
			$build->invoke($this->pb);

			$file = $dir.'/'.$name.'_shortcodes.php';
			$written = is_file($file) ? file_get_contents($file) : '';

			$this->assertStringNotContainsString('INJECTED_SC', $written,
				'A field name that is not an identifier became part of the shortcode batch.');
			$this->assertStringContainsString('sc_legitimate_field', $written,
				'The ordinary field was dropped along with the hostile one.');
			$this->assertSame(0, $this->lintGenerated((string) substr($written, strlen("<?php\n"))),
				'The generated shortcode batch is not valid PHP.');
		}
		finally
		{
			foreach((array) glob($dir.'/*') as $f) { @unlink($f); }
			@rmdir($dir);
			unset($_POST['bullets_ui']);
		}
	}

	/**
	 * @param string $xml the plugin.xml to read
	 * @return string[] the summary box's value, then the description box's text, as {@see e_pluginbuilder::pluginXml()} fills them from $xml
	 */
	protected function summaryAndDescriptionFilledFrom($xml)
	{
		e107::coreLan('plugin', true);
		$name = 'e107pbtest'.bin2hex(random_bytes(4));
		$this->getModule('\Helper\Unit')->writeAppFile('e107_plugins/'.$name.'/plugin.xml', $xml);
		$this->pb->pluginName = $name;

		$form = $this->pb->pluginXml();

		return array(
			implode('', $this->attributesOf($form, "//input[@name='xml[summary-summary]']/@value")),
			implode('', $this->attributesOf($form, "//textarea[@name='xml[description-description]']")),
		);
	}

	public function testPluginXmlReadsASummaryAndDescriptionWithoutALanAttribute()
	{
		list($summary, $description) = $this->summaryAndDescriptionFilledFrom('<?xml version="1.0" encoding="utf-8"?>
<e107Plugin name="Test" version="1.0" date="2024-01-01" compatibility="2.0">
	<author name="admin" url="https://example.test" />
	<summary>Plain summary text</summary>
	<description>Plain description text</description>
	<category>misc</category>
</e107Plugin>');

		$this->assertSame('Plain summary text', $summary);
		$this->assertSame('Plain description text', $description);
	}

	public function testPluginXmlReadsTheTextOfASummaryAndDescriptionWithALanAttribute()
	{
		list($summary, $description) = $this->summaryAndDescriptionFilledFrom('<?xml version="1.0" encoding="utf-8"?>
<e107Plugin name="Test" version="1.0" date="2024-01-01" compatibility="2.0">
	<author name="admin" url="https://example.test" />
	<summary lan="">Summary text beside a lan attribute</summary>
	<description lan="">Description text beside a lan attribute</description>
	<category>misc</category>
</e107Plugin>');

		$this->assertSame('Summary text beside a lan attribute', $summary);
		$this->assertSame('Description text beside a lan attribute', $description);
	}

	/**
	 * @param string|null $from the directory to run it from, where a relative e_PLUGIN then points; null runs it where it is
	 * @return string[] the add-ons {@see e_pluginbuilder::addons()} offers a box for, in order, with the warning stack emptied first
	 */
	protected function offeredAddons($from = null)
	{
		e107::getPlugin();
		e107::getForm();
		e107::getMessage()->reset('warning');
		$addons = new \e107\Reflection\ReflectionMethod('e_pluginbuilder', 'addons');
		$cwd = getcwd();

		try
		{
			chdir($from === null ? $cwd : $from);
			$html = $addons->invoke($this->pb);
		}
		finally
		{
			chdir($cwd);
		}

		return $this->attributesOf($html, "//input[@name='addons[]']/@value");
	}

	public function testAddonsOffersOnlyTheGeneratedFilesAndWarnsWhenTheBlankPluginIsMissing()
	{
		$this->assertStringStartsWith('./', e_PLUGIN,
			'This test hides _blank by moving the working directory, which needs e_PLUGIN to be relative to it.');

		$root = sys_get_temp_dir().'/e107pbtest'.bin2hex(random_bytes(4));
		$plugins = $root.'/'.basename(e_PLUGIN);
		mkdir($plugins, 0700, true);

		try
		{
			$offered = $this->offeredAddons($root);
		}
		finally
		{
			rmdir($plugins);
			rmdir($root);
		}

		$warnings = (array) e107::getMessage()->get('warning', 'default', true);

		$this->assertSame(array('_blank_template', '_blank_shortcodes'), $offered);
		$this->assertCount(1, $warnings);
		$this->assertStringContainsString('_blank', (string) reset($warnings));
	}

	public function testAddonsOffersTheBlankPluginsAddonsWhenItIsThere()
	{
		$offered = $this->offeredAddons();

		$this->assertContains('_blank_setup', $offered);
		$this->assertContains('_blank_menu', $offered);
		$this->assertContains('_blank_template', $offered);
		$this->assertEmpty(e107::getMessage()->get('warning', 'default', true));
	}

	public function testBuildAdminUI()
	{
		$result = $this->pb->buildAdminUI($this->posted, 'pluginfolder', 'PluginTitle');
		$expected = "'example_id'              => array ( 'title' => LAN_ID, 'type' => 'number', 'data' => 'int', 'width' => '5%', 'help' => '', 'readParms' => [], 'writeParms' => [], 'class' => 'left', 'thclass' => 'left',)";
		$this->assertStringContainsString($expected, $result);

	//	file_put_contents(__DIR__."/testBuild.php", "<?php\n\n".$result);

	}

/*	public function isValidCode($code)
	{
		$temp_file = tempnam(sys_get_temp_dir(), 'PHP');
		file_put_contents($temp_file, $code);
		$output = shell_exec("php -l $temp_file");
		unlink($temp_file);

		if (strpos($output, 'No syntax errors detected') === false)
		{
			return $output;
		   $this->fail("The code is not valid. Error message: $output");
		}

		return true;

	}*/


}
