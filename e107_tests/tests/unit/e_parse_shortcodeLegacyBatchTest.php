<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

/**
 * What a template shows for the codes of an old `SC_BEGIN` / `SC_END` file, read by {@see e_parse_shortcode::parse_scbatch()}, and for the values of others on the same page.
 */
class e_parse_shortcodeLegacyBatchTest extends \Codeception\Test\Unit
{
	/** @var e_parse_shortcode */
	private $parser;

	public function _before()
	{
		$this->parser = new e_parse_shortcode();
	}

	/**
	 * @param array $codes the code of each shortcode, by its name
	 * @return array what the parser returns for a file with these codes
	 */
	private function read($codes)
	{
		$lines = array();

		foreach ($codes as $name => $code)
		{
			$lines[] = "SC_BEGIN $name\n";
			$lines[] = "$code\n";
			$lines[] = "SC_END\n";
		}

		return $this->parser->parse_scbatch($lines, 'lines');
	}

	/**
	 * @return array
	 */
	public function ordinaryValues()
	{
		return array(
			'words'        => array('Opening hours', 'Opening hours'),
			'markup'       => array('<b>Tom &amp; Jerry</b>', '<b>Tom &amp; Jerry</b>'),
			'a number'     => array(42, 42),
			'digits'       => array('0', '0'),
			'nothing'      => array('', ''),
			'no value'     => array(null, ''),
		);
	}

	/**
	 * @dataProvider ordinaryValues
	 */
	public function testAValueIsShownAsItIsWhenAFileHasItsNameToo($value, $shown)
	{
		$this->read(array('LEGACY_TITLE' => "return 'from the file';"));

		self::assertSame("[$shown]", $this->parser->parseCodes('[{LEGACY_TITLE}]', true, array('LEGACY_TITLE' => $value)));
	}

	public function testTheCodesOfAFileAreRunWithTheirParameters()
	{
		$codes = $this->read(array(
			'LEGACY_TITLE' => "return 'title';",
			'LEGACY_PARM'  => "return is_array(\$parm) ? implode('+', \$parm) : \$parm;",
			'LEGACY_MODE'  => "return \$sc_mode;",
			'LEGACY_EMPTY' => '',
		));

		$shown = array(
			'{LEGACY_TITLE}'          => 'title',
			'{LEGACY_PARM}'           => '',
			'{LEGACY_PARM=short}'     => 'short',
			'{LEGACY_PARM: a=1&b=2}'  => '1+2',
			'{LEGACY_MODE|list}'      => 'list',
			'{LEGACY_MODE|list=wide}' => 'list',
			'{LEGACY_EMPTY}'          => '',
		);

		foreach ($shown as $template => $expected)
		{
			self::assertSame($expected, $this->parser->parseCodes($template, true, $codes), $template);
		}
	}

	public function testTheCodesOfAFileOnDiskAreRunWhenReadFromItAndFromTheCache()
	{
		$name = 'legacy_batch_'.uniqid().'.php';
		$this->getModule('\Helper\Unit')->writeAppFile('e107_plugins/'.$name, "<?php\n/*\nSC_BEGIN LEGACY_TITLE\n\$title = 'Grüße';\nreturn \$title.' '.\$parm;\nSC_END\n*/\n");
		$path = realpath(e_PLUGIN.$name);
		$cache = e107::getCache();
		$active = $cache->SystemCacheActive;
		$cache->SystemCacheActive = true;

		try
		{
			foreach (array('file', 'cache') as $source)
			{
				$parser = new e_parse_shortcode();

				self::assertSame('Grüße short', $parser->parseCodes('{LEGACY_TITLE=short}', true, $parser->parse_scbatch($path)), $source);

				$this->getModule('\Helper\Unit')->writeAppFile('e107_plugins/'.$name, '');
			}
		}
		finally
		{
			$cache->SystemCacheActive = $active;
			$cache->clear_sys('nomd5_scbatch_'.md5($path));
		}
	}

	public function testACodeIsRunUnderItsOwnNameOnly()
	{
		$codes = $this->read(array('LEGACY_TITLE' => "return 'title';", 'LEGACY_OTHER' => "return 'other';"));

		self::assertSame($codes['LEGACY_OTHER'], $this->parser->parseCodes('{LEGACY_TITLE}', true, array('LEGACY_TITLE' => $codes['LEGACY_OTHER'])));
	}

	public function testTheCodesOfEveryFileOnAPageAreRun()
	{
		$first = $this->read(array('LEGACY_TITLE' => "return 'first title';", 'LEGACY_FIRST' => "return 'first';"));
		$second = $this->read(array('LEGACY_TITLE' => "return 'second title';", 'LEGACY_SECOND' => "return 'second';"));

		self::assertSame('first title, first', $this->parser->parseCodes('{LEGACY_TITLE}, {LEGACY_FIRST}', true, $first));
		self::assertSame('second title, second', $this->parser->parseCodes('{LEGACY_TITLE}, {LEGACY_SECOND}', true, $second));
		self::assertSame('second title, first, second', $this->parser->parseCodes('{LEGACY_TITLE}, {LEGACY_FIRST}, {LEGACY_SECOND}', true, array_merge($first, $second)));
	}
}
