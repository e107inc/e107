<?php
/**
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 *
 */

/**
 * @group plugins
 *
 * Wherever the private messenger names a member on a page, a display name stored with markup prints as text.
 */
class pm_shortcodesTest extends \Codeception\Test\Unit
{
	use \Test\BootedCli;
	use \Test\MemberRows;
	use \Test\PostClasses;

	/** @var plugin_pm_pm_shortcodes */
	private $sc;

	protected function _before()
	{
		require_once(e_PLUGIN.'pm/pm_shortcodes.php');

		$this->sc = $this->make('plugin_pm_pm_shortcodes');
		$this->sc->setVars(array('pm_from' => 5, 'pm_to' => 6, 'user_name' => self::storedName()));
		$this->sc->pmBlocked = array('pm_block_from' => 5, 'user_name' => self::storedName());
	}

	/** A site whose e_SELF follows the address typed, as the multisite plugin's e_SELF_OVERRIDE makes it. */
	public function testThePageLinksKeepAnAddressHoldingCommas()
	{
		$php = "require_once(e_PLUGIN.'pm/pm_shortcodes.php'); "
			."\$sc = (new ReflectionClass('plugin_pm_pm_shortcodes'))->newInstanceWithoutConstructor(); "
			."\$sc->pmPrefs = array('perpage' => 1); \$sc->pmNextPrev = array('start' => 0, 'total' => 2); "
			."echo \$sc->sc_pm_nextprev('inbox');";

		$page = $this->outputOfBootedCli($php, '', array('e_SELF_OVERRIDE' => true),
			array('REQUEST_URI' => '/e107_plugins/pm/pm.php'.\Test\PagerAddress::COMMA_PATH.'?inbox', 'QUERY_STRING' => 'inbox'));

		self::assertStringContainsString('/pm.php/talk%2Crelabelled%2Crelabelled/?inbox.1', $page,
			"no page link keeps the address and reaches the second page:\n".$page);
		\Test\PagerAddress::seePagesLabelledByNumber($this, $page);
	}

	public function testTheSenderPrintsAStoredNameAsText()
	{
		$this->assertPrintedAsText($this->sc->sc_pm_from(), $this->sc->sc_pm_from('link'));
	}

	public function testTheRecipientPrintsAStoredNameAsText()
	{
		$this->assertPrintedAsText($this->sc->sc_pm_to(), $this->sc->sc_pm_to('link'));
	}

	public function testTheRecipientsOfASendToManyPrintAStoredNameAsText()
	{
		$this->sc->setVars(array('pm_to' => self::storedName().', e107tests'));

		self::assertStringEndsWith(' '.self::storedNameAsText().', e107tests', $this->sc->sc_pm_to());
	}

	public function testABlockedSenderPrintsAStoredNameAsText()
	{
		$this->assertPrintedAsText($this->sc->sc_pm_blocked_user(), $this->sc->sc_pm_blocked_user('link'));
	}

	public function testAnAttachmentPrintsItsNameAsText()
	{
		$this->sc->setVars(array('pm_id' => 3, 'pm_attachments' => '1700000000_5_12_tea.pdf'.chr(0).'1700000000_5_13_a <name-x>.pdf'));

		$html = $this->sc->sc_pm_attachments();

		self::assertStringContainsString("'>tea.pdf</a>", $html);
		self::assertStringContainsString("'>a &lt;name-x&gt;.pdf</a>", $html);
	}

	public function testTheSendFormsRecipientPrintsAStoredNameAsText()
	{
		$this->sc->setVars(array('pm_from' => 5, 'from_name' => self::storedName()));

		foreach(array($this->sc->sc_pm_form_to(), $this->sc->sc_pm_form_touser()) as $html)
		{
			self::assertStringNotContainsString('<name-x', $html);
			self::assertStringEndsWith(' />'.self::storedNameAsText(), $html);
		}
	}

	public function testTheComposeFormsRecipientListPrintsAStoredNameAsText()
	{
		$this->sc->setVars(array());
		$this->haveMemberNamed(self::storedName(), 'e107tests_pm_compose_named');

		try
		{
			$list = $this->sc->sc_pm_form_touser();
		}
		finally
		{
			$this->dropMemberRows();
		}

		self::assertStringNotContainsString('<name-x', $list);
		self::assertStringContainsString('>'.self::storedNameAsText().'</option>', $list);
	}

	public function testAQuotedReplyKeepsAMessageThatNamesATagAText()
	{
		$boxes = $this->quotedReplyBoxes('Bea &lt;b&gt;', 'Use &lt;b&gt;, 5 &lt; 6');

		self::assertStringContainsString("=Bea &amp;lt;b&gt;]\nUse &amp;lt;b&gt;, 5 &amp;lt; 6[/quote", $boxes[e_UC_PUBLIC], 'to somebody whose reply is saved as HTML');
		self::assertStringContainsString("=Bea &lt;b&gt;]\nUse &lt;b&gt;, 5 &lt; 6[/quote", $boxes[e_UC_NOBODY], 'to anybody else');
	}

	public function testAQuotedReplyPrintsAStoredNameAsTextInTheMessageBox()
	{
		$name = '&lt;/textarea&gt;'.self::storedNameAsText();

		foreach($this->quotedReplyBoxes('</textarea>'.self::storedName(), 'the message') as $class => $box)
		{
			self::assertSame(1, substr_count($box, '</textarea>'));
			self::assertStringContainsString('='.($class === e_UC_PUBLIC ? str_replace('&lt;', '&amp;lt;', $name) : $name)."]\nthe message[/quote", $box);
		}
	}

	/**
	 * @param string $from the name of the message's author, as stored
	 * @param string $text the message, as stored
	 * @return string[] the box of a reply that quotes it, by the class that may post HTML while it is drawn: everybody or nobody
	 */
	private function quotedReplyBoxes($from, $text)
	{
		$this->sc->setVars(array('pm_from' => 5, 'from_name' => $from, 'pm_text' => $text));
		$_POST['quote'] = 1;
		$boxes = array();

		try
		{
			foreach(array(e_UC_PUBLIC, e_UC_NOBODY) as $class)
			{
				$boxes[$class] = $this->withPostClasses($class, e_UC_NOBODY, function ()
				{
					return $this->sc->sc_pm_form_message();
				});
			}
		}
		finally
		{
			unset($_POST['quote']);
		}

		return $boxes;
	}

	/**
	 * @param string $plain
	 * @param string $link
	 * @return void
	 */
	private function assertPrintedAsText($plain, $link)
	{
		self::assertSame(self::storedNameAsText(), $plain);
		self::assertStringNotContainsString('<name-x', $link);
		self::assertStringContainsString("'>".self::storedNameAsText().'</a>', $link);
	}
}
