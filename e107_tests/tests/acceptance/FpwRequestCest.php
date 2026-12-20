<?php

/**
 * Asking fpw.php for a password reset link: one answer for every outcome, no mail to the site owner, and the one-per-account ration on asking again.
 */
class FpwRequestCest
{
	const PROBE_FILE = 'e107_tests_fpw_request_probe.php';

	const PASSWORD = 'fpw-request-password';

	const MEMBER = 'fpwrequestmember';
	const MEMBER_EMAIL = 'fpwrequestmember@e107-fpw-probe.invalid';
	const NUMBERED_EMAIL = 'fpwrequestnumbered@e107-fpw-probe.invalid';
	const BANNED = 'fpwrequestbanned';
	const BANNED_EMAIL = 'fpwrequestbanned@e107-fpw-probe.invalid';
	const UNVALIDATED = 'fpwrequestunvalidated';
	const UNVALIDATED_EMAIL = 'fpwrequestunvalidated@e107-fpw-probe.invalid';
	const UNKNOWN_EMAIL = 'fpwrequestnobody@e107-fpw-probe.invalid';

	/** The one sentence every request is answered with. */
	const ANSWER = 'If that address belongs to an account here';

	/** Answers the page must never give. */
	const TELLS = array(
		'was not found in database',
		'A request has already been sent',
		'unable to send email',
	);

	/** @var int */
	private $memberId;

	/** @var string */
	private $adminEmail;

	public function _before(AcceptanceTester $I)
	{
		$I->haveProbe(self::PROBE_FILE, $this->probeSource());
		$I->probe('act=clear');
		$I->haveSitePrefUntilAfter('mail_log_options', '1,1');

		$this->memberId = $I->haveMember(self::MEMBER, self::PASSWORD, array('user_email' => self::MEMBER_EMAIL));
		$I->haveMember(self::BANNED, self::PASSWORD, array('user_email' => self::BANNED_EMAIL, 'user_ban' => 1));
		$I->haveMember(self::UNVALIDATED, self::PASSWORD, array('user_email' => self::UNVALIDATED_EMAIL, 'user_ban' => 2));

		$this->adminEmail = $I->grabFromDatabase('e107_user', 'user_email', array('user_id' => 1));
	}

	public function _after(AcceptanceTester $I)
	{
		$I->restoreSitePrefs();
		$I->probe('act=clear');
	}

	public function everyOutcomeGetsTheSameAnswer(AcceptanceTester $I)
	{
		$I->wantTo('learn nothing about who has an account here from asking to reset a password');

		$answers = array();

		foreach(array(
			array('an address nobody here uses', self::UNKNOWN_EMAIL, '1,1', true, '', 0),
			array('text that is not an address', 'fpwrequest-not-an-address', '1,1', true, '', 0),
			array('a member who is sent a link', self::MEMBER_EMAIL, '1,1', true, 'Success', 1),
			array('a member who asked a moment ago', self::MEMBER_EMAIL, '1,1', false, 'Success', 1),
			array('a member whose link cannot be sent', self::MEMBER_EMAIL, '2,0', true, 'Fail', 1),
			array('a banned member', self::BANNED_EMAIL, '1,1', true, '', 0),
			array('an unvalidated member', self::UNVALIDATED_EMAIL, '1,1', true, '', 0),
			array('the main administrator', $this->adminEmail, '1,1', true, '', 0),
		) as $outcome)
		{
			list($who, $address, $mailOptions, $fresh, $mailResult, $mails) = $outcome;

			if($fresh)
			{
				$I->probe('act=clear');
			}

			$I->haveSitePref('mail_log_options', $mailOptions);
			$this->askForReset($I, $address);

			$code = $I->grabResponseCode();
			$body = $I->grabResponseBody();
			$answers[$who] = $I->grabComparableResponseBody();

			$I->assertSame(200, $code, $who.' must be answered, not redirected away');
			$I->assertStringContainsString(self::ANSWER, $body, $who.' must get the one answer');

			foreach(self::TELLS as $tell)
			{
				$I->assertStringNotContainsString($tell, $body, $who.' must not be told "'.$tell.'"');
			}

			$I->assertSame($mails, preg_match_all('/Mail-ID=\S* - '.($mailResult === '' ? '\w+' : $mailResult).'/', $I->grabProbe('act=maillog')),
				$who.' must have taken the path it is named for');
		}

		$first = key($answers);

		foreach($answers as $who => $answer)
		{
			$I->assertSame($answers[$first], $answer, $who.' must be answered with the same page as '.$first.', to the byte');
		}
	}

	public function theMainAdministratorsAddressMailsNobodyAndIsRecordedOncePerWindow(AcceptanceTester $I)
	{
		$I->wantTo('stop a stranger mailing the site owner, or filling the admin log, by naming their address here');

		$this->askForReset($I, $this->adminEmail);
		$this->askForReset($I, $this->adminEmail);
		$body = $I->grabResponseBody();

		$I->assertSame(0, substr_count($I->grabProbe('act=maillog'), 'Mail-ID='),
			'naming the main administrator must mail nobody at all');
		$I->seeNumRecords(1, 'e107_admin_log', array('dblog_eventcode' => 'USET_16'));
		$I->assertStringContainsString(self::ANSWER, $body);
	}

	public function aMemberStillGetsTheirResetLink(AcceptanceTester $I)
	{
		$I->wantTo('still be sent a reset link when I have forgotten my own password');

		$this->askForReset($I, self::MEMBER_EMAIL);

		$I->assertStringContainsString(self::ANSWER, $I->grabResponseBody());
		$I->assertSame(1, $this->mailsSentTo($I, self::MEMBER_EMAIL),
			'the account that asked must still be sent its link');
	}

	public function aSecondRequestForOneAccountSendsNothingUntilTheFirstExpires(AcceptanceTester $I)
	{
		$I->wantTo('not have my inbox filled by somebody who knows my address');

		$this->askForReset($I, self::MEMBER_EMAIL);
		$this->askForReset($I, self::MEMBER_EMAIL);

		$I->assertStringContainsString(self::ANSWER, $I->grabResponseBody(),
			'a request the account already has outstanding is answered like every other');
		$I->assertSame(1, $this->mailsSentTo($I, self::MEMBER_EMAIL),
			'one reset link per account per window, however often it is asked for');
	}

	public function aRequestAfterTheFirstCodeExpiredSendsANewLink(AcceptanceTester $I)
	{
		$I->wantTo('be sent a new reset link once the last one has expired');

		$this->askForReset($I, self::MEMBER_EMAIL);
		$I->updateInDatabase('e107_tmp', array('tmp_time' => time() - 1), array('tmp_ip' => 'pwreset'));
		$this->askForReset($I, self::MEMBER_EMAIL);

		$I->assertStringContainsString(self::ANSWER, $I->grabResponseBody());
		$I->assertSame(2, $this->mailsSentTo($I, self::MEMBER_EMAIL),
			'an expired code must not count as the one outstanding');
	}

	public function aRequestRightAfterAFailedSendSendsTheLink(AcceptanceTester $I)
	{
		$I->wantTo('ask again straight away when my reset link could not be sent');

		$I->haveSitePref('mail_log_options', '2,0');
		$this->askForReset($I, self::MEMBER_EMAIL);
		$I->haveSitePref('mail_log_options', '1,1');
		$this->askForReset($I, self::MEMBER_EMAIL);

		$I->assertStringContainsString(self::ANSWER, $I->grabResponseBody());

		$log = $I->grabProbe('act=maillog');
		$I->assertSame(1, preg_match_all('/ at '.preg_quote(self::MEMBER_EMAIL, '/').' Mail-ID=\S* - Fail/', $log),
			'the first link must have been tried and not sent');
		$I->assertSame(1, preg_match_all('/ at '.preg_quote(self::MEMBER_EMAIL, '/').' Mail-ID=\S* - Success/', $log),
			'a link that could not be sent must not count as the one outstanding');
	}

	public function aResetOutstandingForAnotherAccountDoesNotHoldThisOneBack(AcceptanceTester $I)
	{
		$I->wantTo('be sent my reset link when my login name is the id of somebody who asked for theirs');

		$I->haveMember((string) $this->memberId, self::PASSWORD, array('user_email' => self::NUMBERED_EMAIL));

		$this->askForReset($I, self::MEMBER_EMAIL);
		$this->askForReset($I, self::NUMBERED_EMAIL);

		$I->assertSame(1, $this->mailsSentTo($I, self::NUMBERED_EMAIL),
			'another account\'s outstanding reset must not be taken for this one\'s');
	}

	/**
	 * @param AcceptanceTester $I
	 * @param string $email
	 * @return void
	 */
	private function askForReset(AcceptanceTester $I, $email)
	{
		$I->resetAllCookies();
		$I->sendPostRequest('/fpw.php', array('pwsubmit' => 1, 'email' => $email));
	}

	/**
	 * @param AcceptanceTester $I
	 * @param string $email
	 * @return int
	 */
	private function mailsSentTo(AcceptanceTester $I, $email)
	{
		return substr_count($I->grabProbe('act=maillog'), ' at '.$email.' Mail-ID=');
	}

	/**
	 * @return string
	 */
	private function probeSource()
	{
		return <<<PHP
<?php
// Fixture for FpwRequestCest.
\$_E107['allow_guest'] = true;
require_once(__DIR__.'/class2.php');
{{E107_TEST_PROBE_GUARD}}
header('Content-Type: text/plain');

\$logFile = e_LOG.'mailoutlog.log';
\$act = isset(\$_GET['act']) ? \$_GET['act'] : '';

switch(\$act)
{
	case 'clear':
		@unlink(\$logFile);
		e107::getDb()->delete('tmp', "tmp_ip IN ('pwreset', 'fpwadmin')");
		e107::getDb()->delete('admin_log', "dblog_eventcode='USET_16'");
		echo "PROBE_OK\\n";
		break;

	case 'maillog':
		echo "PROBE_OK\\n";
		echo is_readable(\$logFile) ? file_get_contents(\$logFile) : '';
		break;

	default:
		echo "unknown action\\n";
}
PHP;
	}
}
