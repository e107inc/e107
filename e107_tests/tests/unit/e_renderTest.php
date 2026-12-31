<?php


class e_renderTest extends \Test\Unit
{

	/** @var e_render */
	protected $ns;

	protected function _before()
	{

		try
		{
			$this->ns = $this->make('e_render');
		}

		catch(Exception $e)
		{
			$this->assertTrue(false, $e->getMessage());
		}

		$this->ns->_init(); // load theme preferences.

	}

	public function testSetGetContent()
	{

		$unique = 'news-view-default';

		$this->ns->setUniqueId($unique);
		$this->ns->setContent('title', 'news-title');
		$this->ns->setContent('text', 'news-summary');
		$this->ns->setUniqueId(false); // reset the ID.

		$this->ns->tablerender('caption', 'other', 'default', true); // render a different table.

		$result = $this->ns->setUniqueId($unique)->getContent(); // get content using uniqueId.
		$expected = array('title' => 'news-title', 'text' => 'news-summary',);
		$this->assertEquals($expected, $result);


		$result = $this->ns->getContent('title');
		$this->assertEquals('news-title', $result);


	}


	public function testTablerender()
	{

		$result = $this->ns->tablerender("My Caption", "<p>My Content</p>", 'default', true);
		$this->assertStringContainsString('<h2 class="caption">My Caption</h2><p>My Content</p>', $result);
	}

	public function testARenderOutsideAMenuAreaBeforeAnyStyleIsSetHandsTheThemeNoTotalsAndRaisesNoDeprecation()
	{
		$handed = null;
		$theme = $this->makeEmpty('e_theme_render', array(
			'tablestyle' => function ($caption, $text, $mode = '', $data = array()) use (&$handed)
			{
				$handed = $data;
			},
		));
		(new e107\Reflection\ReflectionProperty('e_render', 'thm'))->setValue($this->ns, $theme);
		$this->ns->eMenuArea = null;
		$this->ns->eSetStyle = null;

		$deprecations = self::deprecationsDuring(function ()
		{
			$this->ns->tablerender('My Caption', '<p>My Content</p>', 'default', true);
		});

		$this->assertSame(array(), $deprecations);
		$this->assertSame(0, $handed['menuArea']);
		$this->assertSame(0, $handed['menuTotal']);
		$this->assertSame('', $handed['setStyle']);
		$this->assertSame('', $handed['styleCount']);
	}

	public function testAMagicShortcodeIsOneThePageHasAValueFor()
	{
		foreach(array_keys($this->ns->getMagicShortcodes()) as $name)
		{
			$this->assertTrue($this->ns->isMagicShortcode($name), $name);
		}

		$this->assertFalse($this->ns->isMagicShortcode('{---CONFIG---}'));
		$this->assertFalse($this->ns->isMagicShortcode('<!-- footer_core_css -->'));
	}

	public function testABoxReturnedInsideALaterBoxDoesNotNameThePage()
	{
		$this->useStubThemeInMainStyle();

		$comments = $this->ns->tablerender('0 Comments', '<ul><li>First!</li></ul>', 'comment', true);
		$this->printBox('Member Profile', '<div>' . $comments . '</div>', 'user');

		$this->assertSame('Member Profile', $this->ns->getMainCaption());
	}

	public function testABoxReturnedInsideAReturnedBoxThatALaterBoxHoldsLetsTheOutermostNameThePage()
	{
		$this->useStubThemeInMainStyle();

		$form = $this->ns->tablerender('Leave a Comment', '<form></form>', 'comment', true);
		$comments = $this->ns->tablerender('0 Comments', '<ul></ul>' . $form, 'comment', true);
		$this->printBox('Member Profile', '<div>' . $comments . '</div>', 'user');

		$this->assertSame('Member Profile', $this->ns->getMainCaption());
	}

	public function testABoxReturnedInsideABoxWithNoCaptionStillNamesThePage()
	{
		$this->useStubThemeInMainStyle();

		$comments = $this->ns->tablerender('0 Comments', '<ul></ul>', 'comment', true);
		$this->printBox('', '<div>' . $comments . '</div>', 'wrapper');

		$this->assertSame('0 Comments', $this->ns->getMainCaption());
	}

	public function testABoxPrintedBeforeANestedPairStillNamesThePage()
	{
		$this->useStubThemeInMainStyle();

		$this->printBox('Welcome', '<p>Hello</p>', 'wm');
		$comments = $this->ns->tablerender('0 Comments', '<ul><li>First!</li></ul>', 'comment', true);
		$this->printBox('Member Profile', '<div>' . $comments . '</div>', 'user');

		$this->assertSame('Welcome', $this->ns->getMainCaption());
	}

	public function testASecondBoxHoldingTheSameReturnedBoxDoesNotDisplaceTheFirstHolder()
	{
		$this->useStubThemeInMainStyle();

		$comments = $this->ns->tablerender('0 Comments', '<ul><li>First!</li></ul>', 'comment', true);
		$this->printBox('Member Profile', '<div>' . $comments . '</div>', 'user');
		$this->printBox('Recent Activity', '<div>' . $comments . '</div>', 'activity');

		$this->assertSame('Member Profile', $this->ns->getMainCaption());
	}

	public function testABoxHoldingOnlyTheTextOfAReturnedBoxDoesNotNameThePage()
	{
		$this->useStubThemeInMainStyle();

		$this->ns->tablerender('0 Comments', '<ul><li>First!</li></ul>', 'comment', true);
		$this->printBox('Member Profile', '<div><ul><li>First!</li></ul></div>', 'user');

		$this->assertSame('0 Comments', $this->ns->getMainCaption());
	}

	public function testABoxReturnedButNotHeldByALaterBoxStillNamesThePage()
	{
		$this->useStubThemeInMainStyle();

		$this->ns->tablerender('Article', '<p>Body</p>', 'news', true);
		$this->printBox('Related', '<ul><li>Elsewhere</li></ul>', 'related');

		$this->assertSame('Article', $this->ns->getMainCaption());
	}

	public function testABoxReturnedBlankIsHeldByNoLaterBox()
	{
		$this->useStubThemeInMainStyle();

		$notice = $this->ns->tablerender('Notice', ' ', 'notice', true);
		$this->printBox('Member Profile', '<div>' . $notice . '</div>', 'user');

		$this->assertSame('Notice', $this->ns->getMainCaption());
	}

	public function testABoxReturnedWithoutItsTextIsHeldByNoLaterBox()
	{
		$this->useStubThemeInMainStyle();

		$notice = $this->ns->tablerender('Notice', '<p>Gone</p>', 'hidden', true);
		$this->printBox('Member Profile', '<div>' . $notice . '</div>', 'user');

		$this->assertSame('Notice', $this->ns->getMainCaption());
	}

	private function useStubThemeInMainStyle()
	{
		$theme = $this->makeEmpty('e_theme_render', array(
			'tablestyle' => function ($caption, $text, $mode)
			{
				echo '<!-- ' . $mode . ' -->';

				if($mode !== 'hidden')
				{
					echo '<section>' . $text . '</section>';
				}
			},
		));
		(new e107\Reflection\ReflectionProperty('e_render', 'thm'))->setValue($this->ns, $theme);
		$this->ns->setStyle('main');
	}

	private function printBox($caption, $text, $mode)
	{
		ob_start();
		$this->ns->tablerender($caption, $text, $mode);
		ob_end_clean();
	}
}
