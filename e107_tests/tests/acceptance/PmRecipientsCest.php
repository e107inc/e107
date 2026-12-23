<?php

/**
 * Who a member may write to, as the send form's every way of naming recipients posts it: one member, several, or a class.
 */
class PmRecipientsCest
{
	const PROBE_FILE = 'e107_tests_pm_recipients_probe.php';
	const PM = '/e107_plugins/pm/pm.php';
	const SUBJECT = 'pm recipients';

	/** LAN_PM_114, which the send form shows for a recipient the class limits forbid. */
	const FORBIDDEN = 'You do not have access to send to this user.';

	/** LAN_PM_16, which a send to a class the form does not offer the sender is refused with. */
	const NOT_THEIR_CLASS = 'Must be member of class';

	/** LAN_PM_17, which a send naming nobody who exists is refused with. */
	const NOT_FOUND = 'User not found';

	/** The start of LAN_PM_117, which a send is refused with when its text is one member's name and a list of names. */
	const TWO_READINGS = 'That can be read as the name of one member and as several names';

	/** LAN_PM_18, which a send to one member who has blocked the sender is refused with. */
	const BLOCKED = 'You are not allowed to send PMs to:';

	/** e_UC_MEMBER and e_UC_NOBODY, which the test process does not define. */
	const CLASS_MEMBER = 253;
	const CLASS_NOBODY = 255;

	const CLASS_STAFF = 62;

	/** A class alice is not in, and one she is. */
	const CLASS_BOARD = 63;
	const CLASS_CREW = 64;

	/** @var int */
	private $alice;

	/** @var int */
	private $bob;

	/** @var int in the staff class */
	private $carol;

	public function _before(AcceptanceTester $I)
	{
		$I->havePluginInstalled('pm');
		$I->haveProbe(self::PROBE_FILE, $this->probeSource());

		$I->haveUserClass(self::CLASS_STAFF, 'fixture_pm_staff');
		$I->haveUserClass(self::CLASS_BOARD, 'fixture_pm_board');
		$I->haveUserClass(self::CLASS_CREW, 'fixture_pm_crew');

		$this->alice = $I->haveForumMember('pmrcptalice', self::CLASS_MEMBER.','.self::CLASS_CREW);
		$this->bob = $I->haveForumMember('pmrcptbob');
		$this->carol = $I->haveForumMember('pmrcptcarol', self::CLASS_MEMBER.','.self::CLASS_STAFF);
	}

	public function _after(AcceptanceTester $I)
	{
		$I->dropPluginInstall('pm');
		$I->dropForumProbe();
		$I->dropPluginProbe();
	}

	public function aMemberLimitedToOneClassCannotWriteToSomeoneOutsideIt(AcceptanceTester $I)
	{
		$this->reset($I, array('send_to_class' => self::CLASS_STAFF));

		$this->send($I, array('pm_to' => (string) $this->bob));
		$page = $I->grabPageSource();

		$I->assertSame(array(), $this->delivered($I));
		$I->assertStringContainsString(self::FORBIDDEN, $page);
	}

	public function aSendToClassNeverStoredLetsAMemberWriteToAnyMember(AcceptanceTester $I)
	{
		$this->reset($I, array('send_to_class' => null));

		$this->send($I, array('pm_to' => 'pmrcptbob'));

		$I->assertSame(array($this->bob), $this->delivered($I));
	}

	public function theSendPageStillRefusesAnIdWithNoAccount(AcceptanceTester $I)
	{
		$this->reset($I, array());

		$I->amOnPage(self::PM.'?send.999999');

		$I->see(self::FORBIDDEN);
	}

	public function aMemberLimitedToOneClassMayWriteToSomeoneInIt(AcceptanceTester $I)
	{
		$this->reset($I, array('send_to_class' => self::CLASS_STAFF));

		$this->send($I, array('pm_to' => 'pmrcptcarol'));

		$I->assertSame(array($this->carol), $this->delivered($I));
	}

	public function aVipCannotBeWrittenToByAMemberOutsideTheirClass(AcceptanceTester $I)
	{
		$this->reset($I, array('vip_class' => self::CLASS_STAFF));

		$this->send($I, array('pm_to' => (string) $this->carol));
		$page = $I->grabPageSource();

		$I->assertSame(array(), $this->delivered($I));
		$I->assertStringContainsString(self::FORBIDDEN, $page);
	}

	public function aSendToSeveralMembersLeavesOutThoseTheLimitForbids(AcceptanceTester $I)
	{
		$this->reset($I, array('send_to_class' => self::CLASS_STAFF, 'multi_class' => self::CLASS_MEMBER));

		$this->send($I, array('pm_to' => 'pmrcptbob, pmrcptcarol'));

		$I->assertSame(array($this->carol), $this->delivered($I));
	}

	public function aSendToSeveralMembersWhomTheLimitAllForbidsIsRefused(AcceptanceTester $I)
	{
		$this->reset($I, array('send_to_class' => self::CLASS_STAFF, 'multi_class' => self::CLASS_MEMBER));

		$this->send($I, array('pm_to' => 'pmrcptbob, admin'));
		$page = $I->grabPageSource();

		$I->assertSame(0, $this->stored($I));
		$I->assertStringContainsString(self::FORBIDDEN, $page);
	}

	public function aSendToSeveralMembersNoneOfWhomExistsIsRefused(AcceptanceTester $I)
	{
		$this->reset($I, array('multi_class' => self::CLASS_MEMBER));

		$this->send($I, array('pm_to' => 'pmrcptnobody1, pmrcptnobody2'));
		$page = $I->grabPageSource();

		$I->assertSame(0, $this->stored($I));
		$I->assertStringContainsString(self::NOT_FOUND, $page);
	}

	public function aTypedNameReachesThatMemberAndNobodyWithANameLikeIt(AcceptanceTester $I)
	{
		$I->haveForumMember('pmrcpt1dave');
		$dave = $I->haveForumMember('pmrcpt_dave');
		$this->reset($I, array());

		$this->send($I, array('pm_to' => 'pmrcpt_dave'));

		$I->assertSame(array($dave), $this->delivered($I));
	}

	public function aTypedNameInASendToSeveralReachesThatMemberAndNobodyWithANameLikeIt(AcceptanceTester $I)
	{
		$I->haveForumMember('pmrcpt1dave');
		$dave = $I->haveForumMember('pmrcpt_dave');
		$this->reset($I, array('multi_class' => self::CLASS_MEMBER));

		$this->send($I, array('pm_to' => 'pmrcpt_dave, pmrcptbob'));

		$delivered = $this->delivered($I);
		sort($delivered);
		$I->assertSame(array($this->bob, $dave), $delivered);
	}

	/**
	 * @example {"to": "pmrcptbob, <John>", "unknown": "&lt;John&gt;"}
	 * @example {"to": "John, pmrcptbob", "unknown": "John"}
	 * @example {"to": "999999,pmrcptbob", "unknown": "999999"}
	 */
	public function aSendToSeveralOfWhomOneDoesNotExistReachesNobody(AcceptanceTester $I, \Codeception\Example $example)
	{
		$this->reset($I, array('multi_class' => self::CLASS_MEMBER));

		$this->send($I, array('pm_to' => $example['to']));
		$page = $I->grabPageSource();

		$I->assertSame(0, $this->stored($I));
		$I->assertStringContainsString(self::NOT_FOUND.': '.$example['unknown'].'<', $page);
	}

	/**
	 * @example {"multi": 253, "name": "pmrcptbob, John", "to": "pmrcptbob, John"}
	 * @example {"multi": 253, "name": "pmrcptbob, pmrcptcarol", "to": "pmrcptbob, pmrcptcarol"}
	 * @example {"multi": 253, "name": "pmrcptbob, pmrcptcarol", "to": "pmrcptbob,pmrcptcarol"}
	 * @example {"multi": 253, "name": "pmrcptbob,", "to": "pmrcptbob,"}
	 * @example {"multi": 255, "name": "pmrcptbob,", "to": "pmrcptbob,"}
	 * @example {"multi": 255, "name": "pmrcptbob, pmrcptbob", "to": "pmrcptbob, pmrcptbob"}
	 */
	public function aNameThatIsAlsoAListOfNamesReachesNobody(AcceptanceTester $I, \Codeception\Example $example)
	{
		$I->haveForumMember($example['name']);
		$this->reset($I, array('multi_class' => $example['multi']));

		$this->send($I, array('pm_to' => $example['to']));
		$page = $I->grabPageSource();

		$I->assertSame(0, $this->stored($I));
		$I->assertStringContainsString(self::TWO_READINGS, $page);
	}

	/**
	 * A sender who may not write to several members can only mean the one with that name.
	 *
	 * @example {"multi": 253, "to": "Pmrcptsmith, John"}
	 * @example {"multi": 255, "to": "Pmrcptsmith, John"}
	 * @example {"multi": 255, "to": "pmrcptbob, pmrcptcarol"}
	 */
	public function aNameWithACommaReachesItsMember(AcceptanceTester $I, \Codeception\Example $example)
	{
		$member = $I->haveForumMember($example['to']);
		$this->reset($I, array('multi_class' => $example['multi']));

		$this->send($I, array('pm_to' => $example['to']));

		$I->assertSame(array($member), $this->delivered($I));
	}

	public function aMemberNamedTwiceGetsOneMessage(AcceptanceTester $I)
	{
		$this->reset($I, array('multi_class' => self::CLASS_MEMBER));

		$this->send($I, array('pm_to' => 'pmrcptbob, '.$this->bob));

		$I->assertSame(array($this->bob), $this->delivered($I));
	}

	public function aNameThatOnlyLooksLikeANumberReachesItsMember(AcceptanceTester $I)
	{
		$member = $I->haveForumMember($this->bob.'.5');
		$this->reset($I, array());

		$this->send($I, array('pm_to' => $this->bob.'.5'));

		$I->assertSame(array($member), $this->delivered($I));
	}

	/**
	 * The suggestions of the form post the numbers of the members that were picked.
	 */
	public function pickedMembersAreReachedWhateverAnybodyIsCalled(AcceptanceTester $I)
	{
		$I->haveForumMember($this->bob.','.$this->carol);
		$this->reset($I, array('multi_class' => self::CLASS_MEMBER));

		$this->send($I, array('pm_to' => $this->bob.','.$this->carol));

		$delivered = $this->delivered($I);
		sort($delivered);
		$I->assertSame(array($this->bob, $this->carol), $delivered);
	}

	/**
	 * @example {"name": "pmrcptbo%"}
	 * @example {"name": "pmrcptbo_"}
	 */
	public function aTypedNameNobodyHasIsNotFound(AcceptanceTester $I, \Codeception\Example $example)
	{
		$this->reset($I, array());

		$this->send($I, array('pm_to' => $example['name']));
		$page = $I->grabPageSource();

		$I->assertSame(0, $this->stored($I));
		$I->assertStringContainsString(self::NOT_FOUND, $page);
	}

	/**
	 * @example {"to": "pmrcpt dave"}
	 * @example {"to": " pmrcpt dave , pmrcpt dave"}
	 */
	public function aTypedNameKeepsTheSpaceInsideIt(AcceptanceTester $I, \Codeception\Example $example)
	{
		$I->haveForumMember('pmrcptdave');
		$dave = $I->haveForumMember('pmrcpt dave');
		$this->reset($I, array());

		$this->send($I, array('pm_to' => $example['to']));

		$I->assertSame(array($dave), $this->delivered($I));
	}

	public function aSendToAClassLeavesOutTheVipsTheSenderMayNotWriteTo(AcceptanceTester $I)
	{
		$this->reset($I, $this->classSends(array('sendall_class' => self::CLASS_MEMBER, 'vip_class' => self::CLASS_STAFF)));

		$this->send($I, array('pm_to' => '', 'pm_userclass' => (string) self::CLASS_MEMBER));

		$delivered = $this->delivered($I);
		$I->assertContains($this->bob, $delivered);
		$I->assertNotContains($this->carol, $delivered);
	}

	public function aBlockHoldsWhenTheBlockerIsNamedInASendToSeveralMembers(AcceptanceTester $I)
	{
		$this->reset($I, array('multi_class' => self::CLASS_MEMBER));
		$I->haveInDatabase('e107_private_msg_block', $this->blockOfAliceBy($this->bob));

		$this->send($I, array('pm_to' => 'pmrcptbob, pmrcptcarol'));

		$I->assertSame(array($this->carol), $this->delivered($I));
		$I->seeInDatabase('e107_private_msg_block', array('pm_block_to' => $this->bob, 'pm_block_count' => 1));
	}

	public function aBlockRefusesASendToTheBlockerAlone(AcceptanceTester $I)
	{
		$this->reset($I, array());
		$I->haveInDatabase('e107_private_msg_block', $this->blockOfAliceBy($this->bob));

		$this->send($I, array('pm_to' => 'pmrcptbob'));
		$page = $I->grabPageSource();

		$I->assertSame(0, $this->stored($I));
		$I->assertStringContainsString(self::BLOCKED, $page);
		$I->seeInDatabase('e107_private_msg_block', array('pm_block_to' => $this->bob, 'pm_block_count' => 1));
	}

	public function aBlockHoldsForASendToAClass(AcceptanceTester $I)
	{
		$this->reset($I, $this->classSends(array('sendall_class' => self::CLASS_MEMBER)));
		$I->haveInDatabase('e107_private_msg_block', $this->blockOfAliceBy($this->bob));

		$this->send($I, array('pm_to' => '', 'pm_userclass' => (string) self::CLASS_MEMBER));

		$delivered = $this->delivered($I);
		$I->assertContains($this->carol, $delivered);
		$I->assertNotContains($this->bob, $delivered);
		$I->seeInDatabase('e107_private_msg_block', array('pm_block_to' => $this->bob, 'pm_block_count' => 1));
	}

	public function aMemberMayWriteToTheirOwnClass(AcceptanceTester $I)
	{
		$dave = $I->haveForumMember('pmrcptdave', self::CLASS_MEMBER.','.self::CLASS_CREW);
		$this->reset($I, $this->classSends(array()));

		$this->send($I, array('pm_to' => '', 'pm_userclass' => (string) self::CLASS_CREW));

		$delivered = $this->delivered($I);
		$I->assertContains($dave, $delivered);
		$I->assertNotContains($this->bob, $delivered);
	}

	/**
	 * @example {"class": "253"}
	 * @example {"class": "63"}
	 * @example {"class": "64,63"}
	 * @example {"class": "64,253"}
	 * @example {"class": "64|63"}
	 */
	public function aClassTheFormDoesNotOfferIsRefused(AcceptanceTester $I, \Codeception\Example $example)
	{
		$I->haveForumMember('pmrcpterin', self::CLASS_MEMBER.','.self::CLASS_BOARD);
		$this->reset($I, $this->classSends(array()));

		$this->send($I, array('pm_to' => '', 'pm_userclass' => $example['class']));
		$page = $I->grabPageSource();

		$I->assertSame(0, $this->stored($I));
		$I->assertStringContainsString(self::NOT_THEIR_CLASS, $page);
	}

	public function anAdministratorIsHeldToTheAllMembersSettingToo(AcceptanceTester $I)
	{
		$this->reset($I, $this->classSends(array()));
		$I->resetAllCookies();
		$I->loginAsDelegatedAdmin('pmrcptadmin', '4');

		$this->send($I, array('pm_to' => '', 'pm_userclass' => (string) self::CLASS_MEMBER));

		$I->assertSame(0, $this->stored($I));
	}

	public function anAdministratorMayWriteToAClassTheyAreNotIn(AcceptanceTester $I)
	{
		$this->reset($I, $this->classSends(array()));
		$I->resetAllCookies();
		$I->loginAsDelegatedAdmin('pmrcptadmin', '4');

		$this->send($I, array('pm_to' => '', 'pm_userclass' => (string) self::CLASS_STAFF));

		$I->assertSame(array($this->carol), $this->delivered($I));
	}

	public function theFormOffersNoClassToLeaveOut(AcceptanceTester $I)
	{
		$this->reset($I, $this->classSends(array()));

		$I->amOnPage(self::PM.'?send');

		$I->seeElement('select[name=pm_userclass] option[value="'.self::CLASS_CREW.'"]');
		$I->dontSeeElement('select[name=pm_userclass] option[value="-'.self::CLASS_CREW.'"]');
	}

	/**
	 * Sending to a class is open to every member, and to all members at once only where these limits say so.
	 *
	 * @param array $limits
	 * @return array
	 */
	private function classSends(array $limits)
	{
		return $limits + array('multi_class' => self::CLASS_MEMBER, 'opt_userclass' => self::CLASS_MEMBER);
	}

	/**
	 * @param int $blocker
	 * @return array a row for private_msg_block, as block_add() writes it
	 */
	private function blockOfAliceBy($blocker)
	{
		return array(
			'pm_block_from' => $this->alice,
			'pm_block_to' => $blocker,
			'pm_block_datestamp' => time() - 60,
			'pm_block_count' => 0,
		);
	}

	/**
	 * Stores these limits over the plugin's defaults, then signs alice in.
	 *
	 * @param AcceptanceTester $I
	 * @param array $prefs pm preference => class id, or null to remove it
	 * @return void
	 */
	private function reset(AcceptanceTester $I, array $prefs)
	{
		$prefs += array(
			'send_to_class' => self::CLASS_MEMBER,
			'vip_class' => self::CLASS_NOBODY,
			'multi_class' => self::CLASS_NOBODY,
			'opt_userclass' => self::CLASS_NOBODY,
			'sendall_class' => self::CLASS_NOBODY,
		);

		$prefs['notify_class'] = self::CLASS_NOBODY;

		foreach($prefs as $name => $class)
		{
			$I->havePluginPref('pm', $name, $class);
		}

		$I->probe('act=reset');
		$I->loginToForum('pmrcptalice');
	}

	/**
	 * Posts the send form as alice, with the fields the form would carry.
	 *
	 * @param AcceptanceTester $I
	 * @param array $to pm_to, and pm_userclass for a class send
	 * @return void
	 */
	private function send(AcceptanceTester $I, array $to)
	{
		$I->sendPostRequest(self::PM, $to + array(
			'postpm'     => '1',
			'numsent'    => '0',
			'pm_subject' => self::SUBJECT,
			'pm_message' => 'Hello.',
			'e-token'    => $I->grabForumToken(self::PM.'?send'),
		));
	}

	/**
	 * @param AcceptanceTester $I
	 * @return int[] the members whose inbox holds this test's message
	 */
	private function delivered(AcceptanceTester $I)
	{
		return array_map('intval', array_filter(explode(',', $this->grabStored($I, 'DELIVERED')), 'strlen'));
	}

	/**
	 * @param AcceptanceTester $I
	 * @return int rows this test's message left, outbox copies included
	 */
	private function stored(AcceptanceTester $I)
	{
		return (int) $this->grabStored($I, 'STORED');
	}

	/**
	 * @param AcceptanceTester $I
	 * @param string $field DELIVERED or STORED
	 * @return string
	 */
	private function grabStored(AcceptanceTester $I, $field)
	{
		if (!preg_match('/'.$field.'=([\d,]*)/', $I->probe('act=stored'), $matches))
		{
			throw new \RuntimeException('The probe reported no '.$field.'.');
		}

		return $matches[1];
	}

	/**
	 * @return string
	 */
	private function probeSource()
	{
		$subject = var_export(self::SUBJECT, true);

		$php = <<<'PHP'
<?php
// Fixture for PmRecipientsCest.
$_E107['allow_guest'] = true;
require_once(__DIR__.'/class2.php');
{{E107_TEST_PROBE_GUARD}}
header('Content-Type: text/plain');

$act = isset($_GET['act']) ? $_GET['act'] : '';
$db = e107::getDb();

switch($act)
{
	case 'reset':
		$db->createQueryBuilder()->delete('private_msg')->where('pm_subject', {{SUBJECT}})->execute();

		echo "PROBE_OK reset\n";
		break;

	case 'stored':
		$rows = $db->createQueryBuilder()->select('pm_to', 'pm_read_del')->from('private_msg')
			->where('pm_subject', {{SUBJECT}})->fetchAll();
		$to = array();
		foreach($rows ?: array() as $row)
		{
			if(!$row['pm_read_del'])
			{
				$to[] = $row['pm_to'];
			}
		}

		echo "PROBE_OK DELIVERED=".implode(',', $to)." STORED=".count($rows ?: array())."\n";
		break;

	default:
		echo "unknown action\n";
}
PHP;

		return str_replace('{{SUBJECT}}', $subject, $php);
	}
}
