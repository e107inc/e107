<?php

/**
 * email.php sends a news item only when {@see e_news_item::load()} would give it to the sender, as print.php does.
 */
class EmailNewsVisibilityCest
{
	const PROBE_FILE = 'e107_tests_email_news_probe.php';

	const MEMBER = 'emailnewsmember';

	/** CONTACT PEOPLE, one of the classes the installer ships, which the member is not in. */
	const CLASS_NOT_HELD = 2;

	const NOBODY = 255;

	public function _before(AcceptanceTester $I)
	{
		$I->haveProbe(self::PROBE_FILE, $this->probeSource());
		$I->probe('act=clear');
		$I->haveSitePrefUntilAfter('mail_log_options', '1,1');

		$I->haveMember(self::MEMBER, self::MEMBER);
		$I->loginAsMember(self::MEMBER, self::MEMBER);
	}

	public function _after(AcceptanceTester $I)
	{
		$I->restoreSitePrefs();
		$I->probe('act=clear');
	}

	public function anItemTheMemberMayReadIsSent(AcceptanceTester $I)
	{
		$marker = $this->sendItem($I, array());

		$I->assertStringContainsString($marker, $this->mailLog($I));
	}

	public function anItemWhoseTextIsCutShortIsSentWithItsExtendedText(AcceptanceTester $I)
	{
		$this->sendItem($I, array('news_body' => '<p>Words</p><p title=&#039;&quot;', 'news_extended' => '<p title=&quot;It&#039;s&quot;>More words</p>'));

		$I->assertMatchesRegularExpression('~<p>Words</p>\s*<p title="It\'s">More words</p>~', $this->mailLog($I));
	}

	public function anItemForAClassTheMemberIsNotInIsNotSent(AcceptanceTester $I)
	{
		$marker = $this->sendItem($I, array('news_class' => (string) self::CLASS_NOT_HELD));

		$I->assertStringNotContainsString($marker, $this->mailLog($I));
	}

	public function anItemVisibleToNoOneIsNotSent(AcceptanceTester $I)
	{
		$marker = $this->sendItem($I, array('news_class' => (string) self::NOBODY));

		$I->assertStringNotContainsString($marker, $this->mailLog($I));
	}

	public function anItemBeforeItsStartDateIsNotSent(AcceptanceTester $I)
	{
		$marker = $this->sendItem($I, array('news_start' => time() + 86400));

		$I->assertStringNotContainsString($marker, $this->mailLog($I));
	}

	public function anItemAfterItsEndDateIsNotSent(AcceptanceTester $I)
	{
		$marker = $this->sendItem($I, array('news_end' => time() - 86400));

		$I->assertStringNotContainsString($marker, $this->mailLog($I));
	}

	public function theAddressItWasSentToIsShownAsText(AcceptanceTester $I)
	{
		$to = '"<b/data-added=1>"@example.test';

		$I->amOnPage('/email.php?referer');
		$source = $I->grabPageSource();
		$I->sendAjaxPostRequest('/email.php?referer', array_merge($this->formFields($I, $source), $this->captcha($I, $source), array(
			'referer'     => 'https://example.test/',
			'email_send'  => $to,
			'emailsubmit' => 'Send',
		)));

		$I->seeInSource('Mail sent to '.htmlspecialchars($to, ENT_QUOTES));
		$I->dontSeeInSource($to);
	}

	/**
	 * Seed an item, open its form as the member, answer the CAPTCHA it was served and send it.
	 *
	 * @param AcceptanceTester $I
	 * @param array $columns e107_news columns over a public, current item
	 * @return string text that only this item's title, body and extended text carry
	 */
	private function sendItem(AcceptanceTester $I, array $columns)
	{
		$marker = uniqid('emailnews', false);

		$id = $I->haveInDatabase('e107_news', \Test\Rows::news(array_merge(array(
			'news_title'     => 'Title '.$marker,
			'news_sef'       => $marker,
			'news_body'      => 'Body '.$marker,
			'news_extended'  => 'Extended '.$marker,
			'news_datestamp' => time() - 3600,
			'news_author'    => 1,
			'news_category'  => 1,
		), $columns)));

		$page = '/email.php?news.'.$id;
		$I->amOnPage($page);
		$source = $I->grabPageSource();

		$I->sendPostRequest($page, array_merge($this->formFields($I, $source), $this->captcha($I, $source), array(
			'email_send'  => 'recipient@example.test',
			'emailsubmit' => 'Send',
		)));

		return $marker;
	}

	/**
	 * @param AcceptanceTester $I
	 * @param string $source the rendered form
	 * @return array the hidden fields the form carries
	 */
	private function formFields(AcceptanceTester $I, $source)
	{
		$I->assertSame(1, preg_match('/name=[\'"]e-token[\'"] value=[\'"]([^\'"]+)[\'"]/', $source, $token),
			'the form must carry a CSRF token');

		return array('e-token' => $token[1], 'referer' => '', 'comment' => '');
	}

	/**
	 * The answer to the CAPTCHA the form was served, read back through the probe from the member's session.
	 *
	 * @param AcceptanceTester $I
	 * @param string $source the rendered form
	 * @return array rand_num and code_verify
	 */
	private function captcha(AcceptanceTester $I, $source)
	{
		$I->assertSame(1, preg_match('/name=[\'"]rand_num[\'"] value=[\'"]([^\'"]+)[\'"]/', $source, $rand),
			'the form must carry a CAPTCHA');

		preg_match('/CODE=(\S+)/', $I->grabProbe('act=captchasecret&rand='.urlencode($rand[1])), $code);
		$I->assertNotEmpty($code, 'the session must hold the answer to the CAPTCHA the form was served');

		return array('rand_num' => $rand[1], 'code_verify' => $code[1]);
	}

	/**
	 * @param AcceptanceTester $I
	 * @return string what the dry run transport recorded
	 */
	private function mailLog(AcceptanceTester $I)
	{
		return $I->grabProbe('act=maillog');
	}

	private function probeSource()
	{
		return <<<'PHP'
<?php
$_E107['allow_guest'] = true;
require_once(__DIR__.'/class2.php');
{{E107_TEST_PROBE_GUARD}}
header('Content-Type: text/plain');

e107::getDb()->delete('online');
e107::getDb()->delete('banlist', 'banlist_bantype IN (2, -2)');

$logFile = e_LOG.'mailoutlog.log';

switch(isset($_GET['act']) ? $_GET['act'] : '')
{
	case 'clear':
		@unlink($logFile);
		echo "PROBE_OK\n";
		break;

	case 'captchasecret':
		$store = e107::getSession('secureImage')->get('secret');
		$rand = isset($_GET['rand']) ? $_GET['rand'] : '';
		echo "PROBE_OK\n";
		echo "CODE=".(isset($store[$rand]) ? $store[$rand] : '')."\n";
		break;

	case 'maillog':
		clearstatcache();
		echo "PROBE_OK\n";
		echo is_readable($logFile) ? file_get_contents($logFile) : '';
		break;

	default:
		echo "unknown action\n";
}
PHP;
	}
}
