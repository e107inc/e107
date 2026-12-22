<?php


/**
 * @group plugins
 */
class siteinfo_shortcodesTest extends \Test\Unit
{

	/** @var siteinfo_shortcodes */
	protected $sc;

	/** @var string the media logo this class writes, named so that no site keeps a file there */
	private $logoFile;

	/** @var array the site logo preference and thumbnail settings as this test found them */
	private $found;

	protected function _before()
	{

		$this->logoFile = e_MEDIA_IMAGE.'e107_tests_6358_logo.png';

		try
		{
			require_once(e_PLUGIN."siteinfo/e_shortcode.php");
			$this->sc = $this->make('siteinfo_shortcodes');
		}
		catch(Exception $e)
		{
			self::fail($e->getMessage());
		}

		$this->found = $this->siteinfoState();

	}

	protected function _after()
	{
		$this->restoreSiteinfoState($this->found);
	}

	/**
	 * The site logo preference and the parser settings {@see siteinfo_shortcodesTest::testSc_logo()} writes.
	 */
	private function siteinfoState()
	{
		$tp = e107::getParser();

		return array(
			'sitelogo'        => e107::getConfig()->get('sitelogo'),
			'thumbWidth'      => $tp->thumbWidth(),
			'thumbHeight'     => $tp->thumbHeight(),
			'thumbCrop'       => $tp->thumbCrop(),
			'modRewriteMedia' => $this->parserProperty('modRewriteMedia')->getValue($tp),
			'staticUrl'       => $this->parserProperty('staticUrl')->getValue($tp),
		);
	}

	/**
	 * Reaches what {@see e_parse} takes through a setter and gives back through no getter.
	 */
	private function parserProperty($name)
	{
		$property = new ReflectionProperty('e_parse', $name);
		$property->setAccessible(true);

		return $property;
	}

	/**
	 * Idempotent, and tolerates the state a failed {@see siteinfo_shortcodesTest::_before()} never captured.
	 */
	private function restoreSiteinfoState($state)
	{
		if(empty($state))
		{
			return;
		}

		$tp = e107::getParser();

		$this->parserProperty('modRewriteMedia')->setValue($tp, $state['modRewriteMedia']);
		$tp->setStaticUrl($state['staticUrl']);
		$tp->thumbWidth($state['thumbWidth']);
		$tp->thumbHeight($state['thumbHeight']);
		$tp->thumbCrop($state['thumbCrop']);
		e107::getConfig()->set('sitelogo', $state['sitelogo']);

		@unlink($this->logoFile);
	}

	public function testSc_sitename()
	{
		$result = $this->sc->sc_sitename();
		self::assertSame('e107', $result);

	}

	public function testSc_sitebutton()
	{

		$result = $this->sc->sc_sitebutton();
		$expected = 'class="sitebutton"><img src="/e107_images/button.png" alt="e107" /></a>';
		self::assertStringContainsString($expected, $result);

		$result = $this->sc->sc_sitebutton(['type'=>'email']);
		$expected = 'button.png';
		self::assertStringContainsString($expected, $result);

		$result = $this->sc->sc_sitebutton(['type'=>'url']);
		self::assertStringContainsString('http', $result);
	}

	public function testAButtonInTheImagesFolderPrintsItsAddress()
	{
		self::assertStringContainsString('<img src="'.e_IMAGE_ABS.'button.png"', $this->buttonStoredAs('{e_IMAGE}button.png'));
	}

	public function testAButtonFromTheMediaManagerPrintsItsAddress()
	{
		self::assertStringContainsString('<img src="'.e_MEDIA_IMAGE_ABS.'2026-12/button.png"', $this->buttonStoredAs('{e_MEDIA_IMAGE}2026-12/button.png'));
	}

	public function testAButtonOnAnotherSitePrintsItsAddress()
	{
		self::assertStringContainsString('<img src="https://example.test/button.png"', $this->buttonStoredAs('https://example.test/button.png'));
	}

	public function testAButtonStoredByVersionOneIsFoundFromTheImagesFolder()
	{
		foreach(array('button.png', 'buttons/button.png', '../e107_files/public/button.png', '/button.png') as $stored)
		{
			self::assertStringContainsString('<img src="'.e_IMAGE_ABS.$stored.'"', $this->buttonStoredAs($stored));
		}
	}

	public function testASiteWithoutAButtonPrintsNone()
	{
		self::assertSame('', $this->buttonStoredAs(''));
	}

	public function testAButtonStoredByTheAddressOfTheImagesFolderKeepsIt()
	{
		self::assertStringContainsString('<img src="'.e_IMAGE_ABS.'button.png"', $this->buttonStoredAs(e_IMAGE_ABS.'button.png'));
	}

	/**
	 * @param string $stored the sitebutton preference, which the child holds from its boot on
	 * @param array $parm the shortcode's parameters
	 * @return string what {SITEBUTTON} prints
	 */
	private function buttonStoredAs($stored, array $parm = array())
	{
		$php = "e107::getConfig()->set('sitebutton', ".var_export($stored, true)."); ";
		$php .= "require_once(e_PLUGIN.'siteinfo/e_shortcode.php'); ";
		$php .= "\$sc = new siteinfo_shortcodes(); echo '@@', \$sc->sc_sitebutton(".var_export($parm, true)."), '@@'; ";

		$printed = $this->outputOfBootedCli($php, '', array('SITEBUTTON' => e107::getParser()->replaceConstants($stored, 'abs')));

		self::assertSame(1, preg_match('/@@(.*)@@/s', $printed, $match), $printed);

		return $match[1];
	}

	public function testSc_sitelogo()
	{
		$result = $this->sc->sc_sitelogo(['w'=>100]);
		self::assertStringContainsString('<img class="logo img-responsive img-fluid"', $result);
		self::assertStringContainsString('width="100"', $result);

		$result2 = $this->sc->sc_sitelogo(['type'=>'url']);
		self::assertStringContainsString('http', $result2);
		self::assertStringContainsString('logo', $result2);

		$result3 = $this->sc->sc_sitelogo(['type'=>'email']);
		self::assertStringContainsString('IMAGE}', $result3);


	}

	public function testSc_logo()
	{
		$tp = e107::getParser();
		$found = $this->siteinfoState();

		try
		{
			$result = $this->sc->sc_logo(['w'=>200, 'h'=>100]);
			$expected = '<img class="logo img-responsive img-fluid" src="/thumb.php?src=e_IMAGE%2FlogoHD.png&amp;w=200&amp;h=100" alt="e107" srcset="/thumb.php?src=e_IMAGE%2FlogoHD.png&amp;w=400&amp;h=200 2x" width="200" height="100"  />';
			self::assertSame($expected, $result);

			$tp->setStaticUrl('https://my.cdn.com/');
			$result = $this->sc->sc_logo(['w'=>240, 'h'=>120]);
			$expected = '<img class="logo img-responsive img-fluid" src="https://my.cdn.com/thumb.php?src=e_IMAGE%2FlogoHD.png&amp;w=240&amp;h=120" alt="e107" srcset="https://my.cdn.com/thumb.php?src=e_IMAGE%2FlogoHD.png&amp;w=480&amp;h=240 2x" width="240" height="120"  />';
			self::assertSame($expected, $result);

			file_put_contents($this->logoFile, 'dummy image content');
			e107::getConfig()->set('sitelogo', '{e_MEDIA_IMAGE}e107_tests_6358_logo.png');
			$tp->setStaticUrl('https://my.cdn.com/');
			$tp->thumbWidth(100);
			$tp->thumbHeight(0);
			$tp->thumbCrop(0);
			$result = $this->sc->sc_logo();
			$expected = '<img class="logo img-responsive img-fluid" src="https://my.cdn.com/thumb.php?src=e_MEDIA_IMAGE%2Fe107_tests_6358_logo.png&amp;w=100&amp;h=0" alt="e107" srcset="https://my.cdn.com/thumb.php?src=e_MEDIA_IMAGE%2Fe107_tests_6358_logo.png&amp;w=200&amp;h=0 2x" width="100"  />';
			self::assertSame($expected, $result);


			$tp->setmodRewriteMedia(true);
			$result = $this->sc->sc_logo(['w'=>240, 'h'=>120]);
			$expected = '<img class="logo img-responsive img-fluid" src="https://my.cdn.com/media/img/240x120/e107_tests_6358_logo.png" alt="e107" srcset="https://my.cdn.com/media/img/480x240/e107_tests_6358_logo.png 2x" width="240" height="120"  />';

			self::assertSame($expected, $result);
		}
		finally
		{
			$this->restoreSiteinfoState($found);
		}

	}

	/**
	 * @see https://github.com/e107inc/e107/issues/6358
	 */
	public function testSc_logoLeavesTheSiteLogoAndItsFileAsItFoundThem()
	{
		$tp = e107::getParser();
		$config = e107::getConfig();

		$config->set('sitelogo', '');
		$tp->thumbWidth(321);
		$tp->thumbHeight(123);
		$tp->thumbCrop(1);
		$seeded = $this->siteinfoState();

		$this->testSc_logo();

		self::assertSame($seeded, $this->siteinfoState(), 'the shortcode test left a shared setting changed');
		self::assertFileDoesNotExist($this->logoFile, 'the media logo file was left behind');
	}

	/**
	 * @see https://github.com/e107inc/e107/issues/5953
	 */
	public function testSc_logoClassParm()
	{
		$default = $this->sc->sc_logo(['w'=>200, 'h'=>100]);
		self::assertStringContainsString('<img class="logo img-responsive img-fluid"', $default);

		$custom = $this->sc->sc_logo(['w'=>200, 'h'=>100, 'class'=>'navbar-brand-image']);
		self::assertStringContainsString('<img class="logo img-responsive img-fluid navbar-brand-image"', $custom);
		self::assertSame($default, str_replace(' navbar-brand-image', '', $custom));

		$stringParm = $this->sc->sc_logo('w=200&h=100&class=navbar-brand-image');
		self::assertSame($custom, $stringParm);

		$injected = $this->sc->sc_logo(['w'=>200, 'h'=>100, 'class'=>'x" onerror="alert(1)']);
		self::assertStringContainsString('class="logo img-responsive img-fluid x&quot; onerror=&quot;alert(1)"', $injected);
		self::assertStringNotContainsString('onerror="', $injected);
	}

}
