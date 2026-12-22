<?php
/**
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 *
 */

namespace e107\User;

use e107\Http\Request;
use e107\Http\Response;
use e107\Passkey\Passkey;
use e107\Passkey\Passkeys;
use e107\Passkey\Refusal;
use e107\Security\Base64Url;
use Test\SoftwareAuthenticator;

/**
 * A member's passkeys page: who may use it, the order of its checks, and what each answer says.
 */
class PasskeySettingsTest extends \Test\Unit
{
	use \Test\MemberRows;
	use \Test\PasskeyFixtures;

	const PAGE = '/e107/index.php?passkeys';

	const SETTINGS = '/e107/usersettings.php';

	const LOGIN = '/e107/login.php';

	const TOKEN = 'the-form-token';

	const PASSWORD = 'the current password';

	const DIGEST = '0123456789abcdef0123456789abcdef';

	const MARKUP = '<b>x</b>[b]y[/b] {SITENAME}';

	/** @var int */
	private $member;

	/** @var int */
	private $other;

	/** @var array[] each service call, as its method then its arguments */
	private $calls;

	/** @var array<string, Refusal> what a service method throws instead of answering */
	private $refusals;

	/** @var string[] */
	private $tokensChecked;

	/** @var string[] */
	private $passwordsTried;

	/** @var string[] 'token' and 'password', in the order the page checked them */
	private $checks;

	/** @var array[] each message queued, as its type then its HTML */
	private $queued;

	/** @var int */
	private $parses;

	/** @var int */
	private $scriptsLoaded;

	protected function _before()
	{
		$this->havePasskeyTable();
		\e107::coreLan('passkey');

		$this->member = $this->haveMemberNamed('Passkey &amp; Settings', 'pk_settings_member');
		$this->other = $this->haveMemberNamed('Passkey Other', 'pk_settings_other');
		$this->calls = array();
		$this->refusals = array();
		$this->tokensChecked = array();
		$this->passwordsTried = array();
		$this->checks = array();
		$this->queued = array();
		$this->parses = 0;
		$this->scriptsLoaded = 0;
	}

	protected function _after()
	{
		$this->dropPasskeyTable();
		$this->dropMemberRows();
	}

	public function testAGuestIsSentToSignInAndNothingIsAsked()
	{
		foreach($this->everyRequest(1) as $request)
		{
			$this->assertRedirect(self::LOGIN, $this->respond(array('userId' => 0) + $request[0], $request[1]));
		}

		$this->assertNothingAsked();
	}

	public function testLoggedInAsIsSentToSettingsBeforeAnyServiceCallOnEveryRequest()
	{
		$passkey = $this->enrolled('Phone');

		foreach($this->everyRequest($passkey->getId()) as $request)
		{
			$this->assertRedirect(self::SETTINGS, $this->respond(array('isLoggedInAs' => true) + $request[0], $request[1]));
		}

		$this->assertNothingAsked();
		self::assertSame(array('Phone'), $this->namesOf($this->member));
	}

	public function testAPostWithoutAValidTokenChangesNothing()
	{
		$passkey = $this->enrolled('Phone');

		foreach(array(self::TOKEN.'x', '', null) as $token)
		{
			foreach($this->everyRequest($passkey->getId()) as $request)
			{
				if(null !== $request[1])
				{
					$this->assertRedirect(self::PAGE, $this->respond($request[0], $request[1], $token));
				}
			}
		}

		self::assertSame(array(), $this->calls);
		self::assertSame(array(), $this->passwordsTried);
		self::assertSame(array_fill(0, 21, array('error', LAN_PASSKEY_FORM_EXPIRED)), $this->queued);
		self::assertSame(array('Phone'), $this->namesOf($this->member));
	}

	public function testTheTokenIsCheckedExplicitlyAndBeforeThePassword()
	{
		$this->respond(array(), array('passkey_action' => 'add', 'passkey_name' => 'n', 'passkey_password' => self::PASSWORD));

		self::assertSame(array('token', 'password'), $this->checks);
		self::assertSame(array(self::TOKEN), $this->tokensChecked);
		self::assertSame(array(self::PASSWORD), $this->passwordsTried);
	}

	public function testWithTheSwitchOffThePageLeadsAwayAndAsksTheServiceNothingElse()
	{
		$passkey = $this->enrolled('Phone');
		$queries = \e107::getDb()->queryCount();

		foreach($this->everyRequest($passkey->getId()) as $request)
		{
			$this->assertRedirect(self::SETTINGS, $this->respond(array('service' => $this->service(true, false)) + $request[0], $request[1]));
		}

		self::assertSame($queries, \e107::getDb()->queryCount());
		self::assertSame(array_fill(0, 10, array('isSwitchedOn')), $this->calls);
		self::assertSame(array(), $this->passwordsTried);
		self::assertSame(array(), $this->queued);
	}

	public function testAWrongPasswordStartsNoEnrolmentAndIsTriedOnce()
	{
		$response = $this->respond(array(), array('passkey_action' => 'add', 'passkey_name' => 'Phone', 'passkey_password' => 'wrong'));

		$this->assertRedirect(self::PAGE, $response);
		self::assertSame(array('wrong'), $this->passwordsTried);
		self::assertSame(array(array('error', LAN_PASSKEY_WRONG_PASSWORD)), $this->queued);
		self::assertSame(array(), $this->callsTo('beginRegistration'));
	}

	public function testTheCreationViewIsOnlyTheAnswerToAStepOnePost()
	{
		foreach(array(array('create' => ''), array('add' => ''), array('passkey_action' => 'add', 'passkey_name' => 'n', 'passkey_password' => self::PASSWORD)) as $query)
		{
			$page = $this->respond(array('query' => $query))->getPage();

			self::assertSame(LAN_PASSKEY_CAPTION, $page->getCaption());
			self::assertStringNotContainsString('data-passkey-ceremony', $page->render());
		}

		self::assertSame(array(), $this->callsTo('beginRegistration'));

		$this->scriptsLoaded = 0;
		$created = $this->begin('Phone')->getPage();

		self::assertSame(LAN_PASSKEY_CREATE_CAPTION, $created->getCaption());
		self::assertSame(0, $this->scriptsLoaded, 'the script is put on the page when the theme draws the body');
		self::assertStringContainsString("data-passkey-ceremony='create'", $created->render());
		self::assertSame(1, $this->scriptsLoaded);
	}

	public function testNothingIsDrawnBeforeTheThemeHeader()
	{
		$this->enrolled('Phone');
		$this->parses = 0;

		$responses = array($this->respond(), $this->begin('Laptop'));

		self::assertSame(0, $this->parses);

		foreach($responses as $response)
		{
			$response->getPage()->render();
		}

		self::assertGreaterThan(0, $this->parses);
	}

	public function testThePagesRefuseATemplateWithoutEveryTextTheyShow()
	{
		$template = \e107::getCoreTemplate('passkey', null, false);
		$calls = array();

		self::assertNotEmpty($template['texts']);

		foreach(array_keys($template['texts']) as $key)
		{
			$without = $template;
			unset($without['texts'][$key]);
			$calls[$key] = function () use ($without)
			{
				new PasskeyPages($without, PasskeySettingsTest::PAGE, '', '', function () {}, function () {}, function () {});
			};
		}

		self::assertEachRefusedAsAnInvalidArgument($calls);
	}

	public function testAPasskeyIsAddedWhenTheSameSignInFinishes()
	{
		$response = $this->finish($this->begin(self::MARKUP), new SoftwareAuthenticator(-7));

		$this->assertRedirect(self::PAGE, $response);
		self::assertSame(array(self::MARKUP), $this->namesOf($this->member));
		self::assertSame(array(array('success', 'Passkey <bdi>&lt;b&gt;x&lt;/b&gt;[b]y[/b] &#123;SITENAME}</bdi> added.')), $this->queued);
	}

	public function testASignInThatChangedBetweenTheStepsCannotFinish()
	{
		$begun = $this->begin('Phone');
		$started = $this->callsTo('beginRegistration');

		foreach(array($this->member.'.'.self::DIGEST.'.another-handle', $this->member.'.fedcba9876543210fedcba9876543210.handle-one') as $token)
		{
			$this->queued = array();

			$response = $this->finish($begun, new SoftwareAuthenticator(-7), $token);

			$this->assertRedirect(self::PAGE, $response);
			self::assertCount(1, $this->queued);
			self::assertSame('error', $this->queued[0][0]);
		}

		$finished = $this->callsTo('finishRegistration');

		self::assertCount(2, $finished);
		self::assertNotSame($started[0][3], $finished[0][3]);
		self::assertNotSame($started[0][3], $finished[1][3]);
		self::assertSame(array(), $this->namesOf($this->member));
	}

	public function testANewSessionIdForTheSameSignInStillFinishes()
	{
		$begun = $this->begin('Phone');

		$this->finish($begun, new SoftwareAuthenticator(-7), $this->member.'.'.self::DIGEST.'.handle-one');

		self::assertSame(array('Phone'), $this->namesOf($this->member), 'the key is drawn from the sign-in token alone, which a regenerated session id leaves as it was');
	}

	public function testNoEnrolmentStartsWithoutARecordOfThisSignIn()
	{
		$tokens = array(
			'',
			$this->member.'.'.self::DIGEST,
			$this->member.'.'.self::DIGEST.'.',
			$this->other.'.'.self::DIGEST.'.handle-one',
		);

		foreach($tokens as $token)
		{
			$response = $this->respond(array('signInToken' => $token), array('passkey_action' => 'add', 'passkey_name' => 'Phone', 'passkey_password' => self::PASSWORD));

			$this->assertRedirect(self::PAGE, $response);
		}

		self::assertSame(array_fill(0, 4, array('error', LAN_PASSKEY_NOT_ADDED)), $this->queued);
		self::assertSame(array(), $this->callsTo('beginRegistration'));
		self::assertSame(array(), $this->passwordsTried);
	}

	public function testNoEnrolmentFinishesWithoutARecordOfThisSignIn()
	{
		$begun = $this->begin('Phone');

		foreach(array('', $this->member.'.'.self::DIGEST) as $token)
		{
			$this->finish($begun, new SoftwareAuthenticator(-7), $token);
		}

		self::assertSame(array(), $this->callsTo('finishRegistration'));
		self::assertSame(array(), $this->namesOf($this->member));
	}

	public function testTheStoredNamesReachTheOptionsAsTheMemberTypedThem()
	{
		$member = $this->haveMemberNamed('Tom &amp; Jerry&#039;s {SITENAME}', 'pk_settings_tom');

		$this->begin('Phone', array(
			'userId'      => $member,
			'loginName'   => 'pk&amp;tom',
			'displayName' => 'Tom &amp; Jerry&#039;s {SITENAME}',
			'signInToken' => $member.'.'.self::DIGEST.'.handle-one',
		));

		$begun = $this->callsTo('beginRegistration');

		self::assertSame(array($member, 'pk&tom', "Tom & Jerry's {SITENAME}"), array_slice($begun[0], 0, 3));
	}

	public function testStartingNamesTheRefusal()
	{
		$expected = array(
			'name'        => LAN_PASSKEY_NAME_REFUSED,
			'cap'         => LAN_PASSKEY_FULL,
			'unavailable' => LAN_PASSKEY_NOT_ADDED,
			'account'     => LAN_PASSKEY_NOT_ADDED,
			'storage'     => LAN_PASSKEY_NOT_ADDED,
		);

		foreach($expected as $reason => $message)
		{
			$this->queued = array();
			$this->refusals = array('beginRegistration' => new Refusal($reason));

			$response = $this->respond(array(), array('passkey_action' => 'add', 'passkey_name' => 'Phone', 'passkey_password' => self::PASSWORD));

			$this->assertRedirect(self::PAGE, $response);
			self::assertSame(array(array('error', $message)), $this->queued, $reason);
		}
	}

	public function testFinishingNamesTheRefusalAndTellsNoDuplicateApart()
	{
		$expected = array(
			'ticket'      => LAN_PASSKEY_TOO_SLOW,
			'cap'         => LAN_PASSKEY_FULL,
			'unavailable' => LAN_PASSKEY_NOT_ADDED,
			'account'     => LAN_PASSKEY_NOT_ADDED,
			'response'    => LAN_PASSKEY_NOT_ADDED,
			'duplicate'   => LAN_PASSKEY_NOT_ADDED,
			'storage'     => LAN_PASSKEY_NOT_ADDED,
		);

		foreach($expected as $reason => $message)
		{
			$this->queued = array();
			$this->refusals = array('finishRegistration' => new Refusal($reason));

			$response = $this->respond(array(), array('passkey_action' => 'create', 'passkey_ticket' => 't', 'passkey_answer' => '{}'));

			$this->assertRedirect(self::PAGE, $response);
			self::assertSame(array(array('error', $message)), $this->queued, $reason);
		}
	}

	public function testATicketTheServiceDoesNotKnowIsTooSlow()
	{
		$response = $this->respond(array(), array('passkey_action' => 'create', 'passkey_ticket' => 'not a ticket', 'passkey_answer' => '{}'));

		$this->assertRedirect(self::PAGE, $response);
		self::assertSame(array(array('error', LAN_PASSKEY_TOO_SLOW)), $this->queued);
	}

	public function testRenameAndRemoveRefuseAnotherMembersPasskey()
	{
		$theirs = $this->enrolled('Theirs', $this->other);

		foreach(array('rename', 'remove') as $view)
		{
			$this->assertRedirect(self::PAGE, $this->respond(array('query' => array($view => (string) $theirs->getId()))));
		}

		$this->respond(array(), array('passkey_action' => 'rename', 'passkey_id' => (string) $theirs->getId(), 'passkey_name' => 'Mine'));
		$this->respond(array(), array('passkey_action' => 'remove', 'passkey_id' => (string) $theirs->getId(), 'passkey_password' => self::PASSWORD));

		self::assertSame(array('Theirs'), $this->namesOf($this->other));
		self::assertSame(array(), $this->callsTo('remove'));
		self::assertSame(array(
			array('error', LAN_PASSKEY_NOT_FOUND),
			array('error', LAN_PASSKEY_NOT_FOUND),
			array('error', LAN_PASSKEY_NOT_RENAMED),
			array('error', LAN_PASSKEY_NOT_FOUND),
		), $this->queued);
	}

	public function testAnIdIsAPositiveNumberWrittenInDigits()
	{
		$passkey = $this->enrolled('Phone');
		$id = (string) $passkey->getId();

		foreach(array($id.' ', ' '.$id, '0'.$id, '+'.$id, '-'.$id, $id.'.0', array($id), '0', '') as $written)
		{
			$this->queued = array();

			$this->respond(array(), array('passkey_action' => 'remove', 'passkey_id' => $written, 'passkey_password' => self::PASSWORD));

			self::assertSame(array(array('error', LAN_PASSKEY_NOT_FOUND)), $this->queued, var_export($written, true));
		}

		self::assertSame(array('Phone'), $this->namesOf($this->member));
	}

	public function testRemovingNeedsTheCurrentPassword()
	{
		$passkey = $this->enrolled(self::MARKUP);
		$id = $passkey->getId();

		$response = $this->respond(array(), array('passkey_action' => 'remove', 'passkey_id' => (string) $id, 'passkey_password' => 'wrong'));

		$this->assertRedirect(self::PAGE.'&remove='.$id, $response);
		self::assertSame(array(self::MARKUP), $this->namesOf($this->member));
		self::assertSame(array(), $this->callsTo('remove'));

		$this->queued = array();
		$response = $this->respond(array(), array('passkey_action' => 'remove', 'passkey_id' => (string) $id, 'passkey_password' => self::PASSWORD));

		$this->assertRedirect(self::PAGE, $response);
		self::assertSame(array(), $this->namesOf($this->member));
		self::assertSame(array(array('success', 'Passkey <bdi>&lt;b&gt;x&lt;/b&gt;[b]y[/b] &#123;SITENAME}</bdi> removed.')), $this->queued);
	}

	public function testARemovalTheServiceRefusesKeepsThePasskey()
	{
		$passkey = $this->enrolled('Phone');
		$this->refusals = array('remove' => new Refusal('storage'));

		$response = $this->respond(array(), array('passkey_action' => 'remove', 'passkey_id' => (string) $passkey->getId(), 'passkey_password' => self::PASSWORD));

		$this->assertRedirect(self::PAGE, $response);
		self::assertSame(array('Phone'), $this->namesOf($this->member));
		self::assertSame(array(array('error', LAN_PASSKEY_NOT_REMOVED)), $this->queued);
	}

	public function testAChangeThatCouldNotBeStoredTellsTheMemberToTryAgain()
	{
		$passkey = $this->enrolled('Phone');
		$begun = $this->begin('Laptop');
		$this->refusals = array_fill_keys(array('beginRegistration', 'finishRegistration', 'remove', 'requireFor', 'stopRequiringFor'), new Refusal('storage'));

		$this->respond(array(), array('passkey_action' => 'add', 'passkey_name' => 'Laptop', 'passkey_password' => self::PASSWORD));
		$this->finish($begun, new SoftwareAuthenticator(-7));
		$this->respond(array(), array('passkey_action' => 'remove', 'passkey_id' => (string) $passkey->getId(), 'passkey_password' => self::PASSWORD));

		$this->respond(array(), array('passkey_action' => 'always_ask', 'passkey_password' => self::PASSWORD));
		$this->respond(array(), array('passkey_action' => 'stop_asking', 'passkey_password' => self::PASSWORD));

		self::assertSame(array(
			array('error', 'The passkey could not be added. Try again.'),
			array('error', 'The passkey could not be added. Try again.'),
			array('error', 'The passkey could not be removed. Try again.'),
			array('error', 'The setting could not be changed. Try again.'),
			array('error', 'The setting could not be changed. Try again.'),
		), $this->queued);
	}

	public function testSwitchingAlwaysAskingOnAndOffNeedsTheCurrentPasswordEachWay()
	{
		$this->enrolled('Phone');
		$html = $this->respond()->getPage()->render();

		self::assertStringContainsString("<form id='passkey-always-ask'", $html);
		self::assertStringContainsString("instead of typing your password. Your password keeps working.</p>", $html);
		self::assertStringContainsString(LAN_PASSKEY_ALWAYS_ASK_WARNING, $html);
		self::assertStringContainsString(LAN_PASSKEY_ALWAYS_ASK_SIGNS_OUT, $html);
		self::assertStringNotContainsString("<form id='passkey-stop-asking'", $html);

		$this->assertRedirect(self::PAGE, $this->respond(array(), array('passkey_action' => 'always_ask', 'passkey_password' => 'wrong')));
		self::assertFalse($this->examplePasskeys(true)->isRequiredFor($this->member));

		$this->assertRedirect(self::PAGE, $this->respond(array(), array('passkey_action' => 'always_ask', 'passkey_password' => self::PASSWORD)));
		self::assertTrue($this->examplePasskeys(true)->isRequiredFor($this->member));

		$html = $this->respond()->getPage()->render();

		self::assertStringContainsString("<form id='passkey-stop-asking'", $html);
		self::assertStringContainsString(LAN_PASSKEY_ALWAYS_ASKS, $html);
		self::assertStringContainsString("instead of typing your password.</p>", $html);
		self::assertStringNotContainsString("<form id='passkey-always-ask'", $html);

		$this->assertRedirect(self::PAGE, $this->respond(array(), array('passkey_action' => 'stop_asking', 'passkey_password' => 'wrong')));
		self::assertTrue($this->examplePasskeys(true)->isRequiredFor($this->member));

		$this->assertRedirect(self::PAGE, $this->respond(array(), array('passkey_action' => 'stop_asking', 'passkey_password' => self::PASSWORD)));
		self::assertFalse($this->examplePasskeys(true)->isRequiredFor($this->member));

		self::assertSame(array(
			array('error', LAN_PASSKEY_WRONG_PASSWORD),
			array('success', LAN_PASSKEY_NOW_ALWAYS_ASKS),
			array('error', LAN_PASSKEY_WRONG_PASSWORD),
			array('success', LAN_PASSKEY_NO_LONGER_ASKS),
		), $this->queued);
		self::assertSame(array(array($this->member)), $this->callsTo('requireFor'));
		self::assertSame(array(array($this->member)), $this->callsTo('stopRequiringFor'));
	}

	public function testWithoutAPasskeyForThisSiteAlwaysAskingIsNotOfferedAndIsRefused()
	{
		foreach(array(false, true) as $elsewhere)
		{
			if($elsewhere)
			{
				$this->plantPasskey($this->member, $this->joinOf($this->member), array('passkey_rp_id' => 'other.example'));
			}

			$html = $this->respond()->getPage()->render();

			self::assertStringNotContainsString("<form id='passkey-always-ask'", $html);
			self::assertStringNotContainsString(LAN_PASSKEY_ALWAYS_ASK_HEADING, $html);

			$this->queued = array();
			$this->assertRedirect(self::PAGE, $this->respond(array(), array('passkey_action' => 'always_ask', 'passkey_password' => self::PASSWORD)));

			self::assertSame(array(array('error', LAN_PASSKEY_ADD_ONE_FIRST)), $this->queued);
			self::assertFalse($this->examplePasskeys(true)->isRequiredFor($this->member));
		}
	}

	public function testWhilePasskeysCannotBeUsedHereAlwaysAskingIsNotOfferedButCanBeStopped()
	{
		$this->enrolled('Phone');

		foreach(self::unavailableAtTheSiteUrl() as $case)
		{
			$html = $this->respond(array('service' => $this->service($case[0], true, $case[1])))->getPage()->render();

			self::assertStringContainsString('<bdi>Phone</bdi>', $html);
			self::assertStringNotContainsString(LAN_PASSKEY_ALWAYS_ASK_HEADING, $html);
		}

		$this->examplePasskeys(true)->requireFor($this->member);
		$html = $this->respond(array('service' => $this->service(false)))->getPage()->render();

		self::assertStringContainsString("<form id='passkey-stop-asking'", $html);

		$this->respond(array('service' => $this->service(false)), array('passkey_action' => 'stop_asking', 'passkey_password' => self::PASSWORD));

		self::assertFalse($this->examplePasskeys(true)->isRequiredFor($this->member));
		self::assertSame(array(array('success', LAN_PASSKEY_NO_LONGER_ASKS)), $this->queued);
	}

	public function testASwitchTheServiceRefusesSaysSoAndChangesNothing()
	{
		$this->enrolled('Phone');
		$this->refusals = array('requireFor' => new Refusal('storage'), 'stopRequiringFor' => new Refusal('storage'));

		$this->respond(array(), array('passkey_action' => 'always_ask', 'passkey_password' => self::PASSWORD));
		$this->examplePasskeys(true)->requireFor($this->member);
		$this->respond(array(), array('passkey_action' => 'stop_asking', 'passkey_password' => self::PASSWORD));

		self::assertTrue($this->examplePasskeys(true)->isRequiredFor($this->member));
		self::assertSame(array(array('error', LAN_PASSKEY_NOT_SWITCHED), array('error', LAN_PASSKEY_NOT_SWITCHED)), $this->queued);
	}

	public function testWhileTheAccountAlwaysAsksItsLastPasskeyForThisSiteSaysWhyItHasNoRemoveLink()
	{
		$phone = $this->enrolled('Phone');
		$this->plantPasskey($this->member, $this->joinOf($this->member), array('passkey_rp_id' => 'other.example'));
		$this->examplePasskeys(true)->requireFor($this->member);
		$html = $this->respond()->getPage()->render();

		self::assertSame(1, substr_count($html, LAN_PASSKEY_LAST_KEPT));
		self::assertStringNotContainsString('&amp;remove='.$phone->getId()."'", $html);
		self::assertSame(1, substr_count($html, '&amp;remove='));

		$this->assertRedirect(self::PAGE, $this->respond(array(), array('passkey_action' => 'remove', 'passkey_id' => (string) $phone->getId(), 'passkey_password' => self::PASSWORD)));
		self::assertSame(array(array('error', LAN_PASSKEY_LAST_KEPT)), $this->queued);

		$laptop = $this->enrolled('Laptop');
		$html = $this->respond()->getPage()->render();

		self::assertStringNotContainsString(LAN_PASSKEY_LAST_KEPT, $html);
		self::assertStringContainsString('&amp;remove='.$phone->getId()."'", $html);

		$this->respond(array(), array('passkey_action' => 'remove', 'passkey_id' => (string) $phone->getId(), 'passkey_password' => self::PASSWORD));
		$html = $this->respond()->getPage()->render();

		self::assertSame(array('Planted', 'Laptop'), $this->namesOf($this->member));
		self::assertStringNotContainsString('&amp;remove='.$laptop->getId()."'", $html);
		self::assertSame(1, substr_count($html, LAN_PASSKEY_LAST_KEPT));
	}

	public function testWhenWhetherTheAccountAlwaysAsksCannotBeReadNeitherFormIsDrawnAndEveryRemoveLinkIs()
	{
		$phone = $this->enrolled('Phone');
		$this->examplePasskeys(true)->requireFor($this->member);
		$this->refusals = array('isRequiredFor' => new Refusal('storage'));
		$html = $this->respond()->getPage()->render();

		self::assertStringNotContainsString(LAN_PASSKEY_ALWAYS_ASK_HEADING, $html);
		self::assertStringNotContainsString(LAN_PASSKEY_LAST_KEPT, $html);
		self::assertStringContainsString('&amp;remove='.$phone->getId()."'", $html);
	}

	public function testTheRemovalConfirmationNamesThePasskeyAsTyped()
	{
		$passkey = $this->enrolled(self::MARKUP);

		$html = $this->respond(array('query' => array('remove' => (string) $passkey->getId())))->getPage()->render();

		self::assertStringContainsString('<bdi>&lt;b&gt;x&lt;/b&gt;[b]y[/b] &#123;SITENAME}</bdi>', $html);
		self::assertStringContainsString("name='passkey_id' value='".$passkey->getId()."'", $html);
		self::assertStringContainsString("name='passkey_password'", $html);
		self::assertStringNotContainsString('<b>x</b>', $html);
	}

	public function testRenaming()
	{
		$passkey = $this->enrolled('Phone');
		$id = $passkey->getId();

		$html = $this->respond(array('query' => array('rename' => (string) $id)))->getPage()->render();

		self::assertStringContainsString("value='Phone'", $html);

		$response = $this->respond(array(), array('passkey_action' => 'rename', 'passkey_id' => (string) $id, 'passkey_name' => str_repeat('n', 101)));

		$this->assertRedirect(self::PAGE.'&rename='.$id, $response);
		self::assertSame(array('Phone'), $this->namesOf($this->member));

		$response = $this->respond(array(), array('passkey_action' => 'rename', 'passkey_id' => (string) $id, 'passkey_name' => self::MARKUP));

		$this->assertRedirect(self::PAGE, $response);
		self::assertSame(array(self::MARKUP), $this->namesOf($this->member));
		self::assertSame(array(array('error', LAN_PASSKEY_NAME_REFUSED), array('success', LAN_PASSKEY_RENAMED)), $this->queued);

		$html = $this->respond(array('query' => array('rename' => (string) $id)))->getPage()->render();

		self::assertStringContainsString("value='&lt;b&gt;x&lt;/b&gt;[b]y[/b] &#123;SITENAME}'", $html);
	}

	public function testTheListShowsEachPasskeyAsTyped()
	{
		$this->enrolled(self::MARKUP);

		$html = $this->respond()->getPage()->render();

		self::assertStringContainsString('<bdi>&lt;b&gt;x&lt;/b&gt;[b]y[/b] &#123;SITENAME}</bdi>', $html);
		self::assertStringNotContainsString('<b>x</b>', $html);
		self::assertStringNotContainsString('<strong>', $html);
		self::assertStringContainsString(LAN_PASSKEY_NEVER_USED, $html);
		self::assertStringContainsString("id='passkey-add'", $html);
	}

	public function testEveryFormPostsBackWithTheFormToken()
	{
		$passkey = $this->enrolled('Phone');
		$pages = array(
			$this->respond(),
			$this->respond(array('query' => array('rename' => (string) $passkey->getId()))),
			$this->respond(array('query' => array('remove' => (string) $passkey->getId()))),
			$this->begin('Laptop'),
		);

		$this->examplePasskeys(true)->requireFor($this->member);
		$pages[] = $this->respond();

		foreach($pages as $response)
		{
			$html = $response->getPage()->render();

			self::assertGreaterThan(0, substr_count($html, '<form'));
			self::assertSame(substr_count($html, '<form'), preg_match_all("#<form id='passkey-[a-z-]+' method='post' action='/e107/index.php\\?passkeys'[^>]*><input type='hidden' name='e-token' value='form-token-value' />#", $html), $html);
			self::assertStringNotContainsString('userlogin', $html);
		}
	}

	public function testUnavailableAtTheSiteUrlWithoutPasskeysLeadsToSettings()
	{
		foreach(self::unavailableAtTheSiteUrl() as $case)
		{
			$this->assertRedirect(self::SETTINGS, $this->respond(array('service' => $this->service($case[0], true, $case[1]), 'siteUrl' => 'https://www.example.org/')));
		}
	}

	public function testUnavailableWithPasskeysListsThemToRemoveOnly()
	{
		$passkey = $this->enrolled('Phone');
		$html = $this->respond(array('service' => $this->service(false)))->getPage()->render();

		self::assertStringContainsString(LAN_PASSKEY_UNAVAILABLE, $html);
		self::assertStringContainsString('&amp;remove='.$passkey->getId(), $html);
		self::assertStringNotContainsString('&amp;rename=', $html);
		self::assertStringNotContainsString("id='passkey-add'", $html);

		$renaming = $this->respond(array('service' => $this->service(false), 'query' => array('rename' => (string) $passkey->getId())))->getPage();

		self::assertSame(LAN_PASSKEY_CAPTION, $renaming->getCaption());

		$this->respond(array('service' => $this->service(false)), array('passkey_action' => 'rename', 'passkey_id' => (string) $passkey->getId(), 'passkey_name' => 'Mine'));
		$this->respond(array('service' => $this->service(false)), array('passkey_action' => 'remove', 'passkey_id' => (string) $passkey->getId(), 'passkey_password' => self::PASSWORD));

		self::assertSame(array(), $this->namesOf($this->member));
		self::assertSame(array(array('error', LAN_PASSKEY_NOT_RENAMED), array('success', 'Passkey <bdi>Phone</bdi> removed.')), $this->queued);
	}

	public function testAFullAccountIsOfferedNoAddForm()
	{
		for($planted = 1; $planted < Passkeys::MOST_PER_ACCOUNT; $planted++)
		{
			$this->plantPasskey($this->member, $this->joinOf($this->member));
		}

		$html = $this->respond()->getPage()->render();

		self::assertStringContainsString("id='passkey-add'", $html);

		$this->enrolled('Phone');
		$this->scriptsLoaded = 0;
		$html = $this->respond()->getPage()->render();

		self::assertStringContainsString(LAN_PASSKEY_FULL, $html);
		self::assertStringNotContainsString("id='passkey-add'", $html);
		self::assertStringNotContainsString('data-passkey-', $html);
		self::assertSame(0, $this->scriptsLoaded);
	}

	public function testAPasskeyMadeForAnotherAddressSaysSoWhilePasskeysWorkAtTheSiteUrl()
	{
		$this->enrolled('Here');
		$this->plantPasskey($this->member, $this->joinOf($this->member), array('passkey_rp_id' => 'shop.example.net', 'passkey_name' => 'Away'));

		foreach(array($this->service(true), $this->service(true, true, array(Passkeys::OBSTACLE_OTHER_ADDRESS))) as $service)
		{
			$html = $this->respond(array('service' => $service))->getPage()->render();

			self::assertSame(1, substr_count($html, 'It does not work at this address.'));
			self::assertStringContainsString("<bdi>Away</bdi><div><small class='text-muted'>Made for shop.example.net. It does not work at this address.", $html);
			self::assertStringContainsString('<bdi>Here</bdi></td>', $html);
		}
	}

	public function testWhilePasskeysCannotBeUsedAtTheSiteUrlNoPasskeySaysItWasMadeForAnotherAddress()
	{
		$this->enrolled('Here');
		$this->plantPasskey($this->member, $this->joinOf($this->member), array('passkey_rp_id' => 'shop.example.net', 'passkey_name' => 'Away'));

		foreach(self::unavailableAtTheSiteUrl() as $case)
		{
			$html = $this->respond(array('service' => $this->service($case[0], true, $case[1]), 'siteUrl' => 'https://www.example.org/'))->getPage()->render();

			self::assertStringContainsString('<bdi>Away</bdi></td>', $html, implode(' ', $case[1]));
			self::assertStringContainsString('<bdi>Here</bdi></td>', $html, implode(' ', $case[1]));
			self::assertStringNotContainsString('It does not work at this address.', $html, implode(' ', $case[1]));
		}
	}

	public function testAtAnotherAddressTheListLinksToThePageAtTheSiteUrl()
	{
		$this->enrolled('Phone');

		foreach(array('https://www.example.org/' => 'https://www.example.org/index.php?passkeys', 'https://example.org:8443/e107' => 'https://example.org:8443/e107/index.php?passkeys') as $siteUrl => $href)
		{
			$html = $this->respond(array('service' => $this->service(true, true, array(Passkeys::OBSTACLE_OTHER_ADDRESS)), 'siteUrl' => $siteUrl))->getPage()->render();

			self::assertStringContainsString("<div class='alert alert-info'>Passkeys on this site work at <a href='".$href."'>".$siteUrl."</a>. You can still remove the ones you have.</div>", $html);
			self::assertStringNotContainsString(LAN_PASSKEY_UNAVAILABLE, $html);
			self::assertStringNotContainsString("id='passkey-add'", $html);
		}
	}

	public function testAtAnotherAddressAMemberWithoutPasskeysIsShownWhereTheyWork()
	{
		$html = $this->respond(array('service' => $this->service(true, true, array(Passkeys::OBSTACLE_OTHER_ADDRESS)), 'siteUrl' => 'https://www.example.org/'))->getPage()->render();

		self::assertStringContainsString("<div class='alert alert-info'>Passkeys on this site work at <a href='https://www.example.org/index.php?passkeys'>https://www.example.org/</a>.</div>", $html);
		self::assertStringContainsString(LAN_PASSKEY_NONE, $html);
		self::assertStringNotContainsString(LAN_PASSKEY_STILL_REMOVE, $html);
		self::assertStringNotContainsString("id='passkey-add'", $html);
	}

	public function testTheLinkToTheSiteUrlIsEscapedInItsTextAndItsAddress()
	{
		$this->enrolled('Phone');
		$html = $this->respond(array('service' => $this->service(true, true, array(Passkeys::OBSTACLE_OTHER_ADDRESS)), 'siteUrl' => "https://example.org/a'\"<b>{SITENAME}/"))->getPage()->render();

		self::assertStringContainsString("<a href='https://example.org/a&#039;&quot;&lt;b&gt;&#123;SITENAME}/index.php?passkeys'>https://example.org/a&#039;&quot;&lt;b&gt;&#123;SITENAME}/</a>", $html);
	}

	public function testTheFormToAddOneComesWithTheNotesTheScriptShowsInItsPlace()
	{
		foreach(array(array(), array('Phone')) as $names)
		{
			foreach($names as $name)
			{
				$this->enrolled($name);
			}

			$this->scriptsLoaded = 0;
			$html = $this->respond(array('siteUrl' => 'https://www.example.org/'))->getPage()->render();
			$insecure = $this->between($html, "<div data-passkey-insecure='' hidden='hidden'>", "<div data-passkey-unsupported='' hidden='hidden'>");
			$unsupported = $this->between($html, "<div data-passkey-unsupported='' hidden='hidden'>", "<div data-passkey-add=''>");
			$still = array() === $names ? '' : ' You can still remove the ones you have.';

			self::assertStringContainsString("<div class='alert alert-info'>Passkeys on this site work at <a href='https://www.example.org/index.php?passkeys'>https://www.example.org/</a>.".$still.'</div>', $insecure);
			self::assertStringContainsString("<div class='alert alert-warning'>".LAN_PASSKEY_BROWSER_CANNOT.'</div>', $unsupported);
			self::assertStringStartsWith("<form id='passkey-add' ", $this->between($html, "<div data-passkey-add=''>", '</form>'));
			self::assertSame(1, $this->scriptsLoaded);
		}
	}

	public function testWithoutTheFormToAddOneThereAreNoNotesForTheScript()
	{
		$this->enrolled('Phone');

		foreach(array($this->service(false), $this->service(true, true, array(Passkeys::OBSTACLE_OTHER_ADDRESS))) as $service)
		{
			$this->scriptsLoaded = 0;
			$html = $this->respond(array('service' => $service))->getPage()->render();

			self::assertStringNotContainsString('data-passkey-', $html);
			self::assertSame(0, $this->scriptsLoaded);
		}
	}

	public function testAnyOtherObstacleAloneOrBesideAnotherAddressKeepsTheGenericNote()
	{
		$this->enrolled('Phone');

		foreach(self::unavailableAtTheSiteUrl() as $case)
		{
			$html = $this->respond(array('service' => $this->service($case[0], true, $case[1]), 'siteUrl' => 'https://www.example.org/'))->getPage()->render();

			self::assertStringContainsString("<div class='alert alert-info'>".LAN_PASSKEY_UNAVAILABLE.' '.LAN_PASSKEY_STILL_REMOVE.'</div>', $html);
			self::assertStringNotContainsString('Passkeys on this site work at', $html);
		}
	}

	public function testTheCreationViewCarriesTheOptionsAndTheTicketIntact()
	{
		$html = $this->begin(self::MARKUP, array('displayName' => self::MARKUP." '\""))->getPage()->render();
		$options = $this->optionsIn($html);
		$begun = $this->callsTo('beginRegistration');

		self::assertSame(self::MARKUP." '\"", $options['user']['displayName']);
		self::assertSame(self::MARKUP." '\"", $begun[0][2]);
		self::assertStringNotContainsString('{SITENAME}', $html);
		self::assertSame('', $this->between($html, "name='passkey_answer' value='", "'"));
		self::assertNotSame('', $this->ticketIn($html));
	}

	/**
	 * @param string $url
	 * @param Response $response
	 * @return void
	 */
	private function assertRedirect($url, Response $response)
	{
		self::assertTrue($response->isRedirect());
		self::assertSame(303, $response->getStatusCode());
		self::assertSame($url, $response->getHeaderLine('Location'));
	}

	/**
	 * @return void
	 */
	private function assertNothingAsked()
	{
		self::assertSame(array(), $this->calls);
		self::assertSame(array(), $this->tokensChecked);
		self::assertSame(array(), $this->passwordsTried);
		self::assertSame(array(), $this->queued);
	}

	/**
	 * @param int $id a passkey of the member's
	 * @return array[] a GET of each view and a POST of each action with the right password, each as {@see PasskeySettingsTest::respond()} takes them
	 */
	private function everyRequest($id)
	{
		$id = (string) $id;

		return array(
			array(array(), null),
			array(array('query' => array('rename' => $id)), null),
			array(array('query' => array('remove' => $id)), null),
			array(array(), array('passkey_action' => 'add', 'passkey_name' => 'n', 'passkey_password' => self::PASSWORD)),
			array(array(), array('passkey_action' => 'create', 'passkey_ticket' => 't', 'passkey_answer' => '{}')),
			array(array(), array('passkey_action' => 'rename', 'passkey_id' => $id, 'passkey_name' => 'Renamed')),
			array(array(), array('passkey_action' => 'remove', 'passkey_id' => $id, 'passkey_password' => self::PASSWORD)),
			array(array(), array('passkey_action' => 'always_ask', 'passkey_password' => self::PASSWORD)),
			array(array(), array('passkey_action' => 'stop_asking', 'passkey_password' => self::PASSWORD)),
			array(array(), array('passkey_action' => 'unknown')),
		);
	}

	/**
	 * @param array $with {@see PasskeySettingsTest::settings()}
	 * @param array|null $form the fields posted; a GET when null
	 * @param string|null $token the e-token posted with them; none when null
	 * @return Response
	 */
	private function respond(array $with = array(), $form = null, $token = self::TOKEN)
	{
		if(null === $form)
		{
			return $this->settings($with)->handle(new Request('GET', 'passkeys'));
		}

		return $this->settings($with + array('post' => (null === $token ? array() : array('e-token' => $token)) + $form))->handle(new Request('POST', 'passkeys'));
	}

	/**
	 * @param string $name
	 * @param array $with
	 * @return Response the creation view
	 */
	private function begin($name, array $with = array())
	{
		$response = $this->respond($with, array('passkey_action' => 'add', 'passkey_name' => $name, 'passkey_password' => self::PASSWORD));

		self::assertFalse($response->isRedirect(), var_export($this->queued, true));

		return $response;
	}

	/**
	 * @param Response $begun {@see PasskeySettingsTest::begin()}
	 * @param SoftwareAuthenticator $authenticator
	 * @param string|null $signInToken
	 * @return Response
	 */
	private function finish(Response $begun, SoftwareAuthenticator $authenticator, $signInToken = null)
	{
		$html = $begun->getPage()->render();
		$options = $this->optionsIn($html);
		$answer = $authenticator->create($options['rp']['id'], 'https://example.org', $options['challenge'], Base64Url::decode($options['user']['id']));
		$form = array('passkey_action' => 'create', 'passkey_ticket' => $this->ticketIn($html), 'passkey_answer' => $answer);

		return $this->respond(null === $signInToken ? array() : array('signInToken' => $signInToken), $form);
	}

	/**
	 * @param string $name
	 * @param int|null $userId the member's when null
	 * @return Passkey
	 */
	private function enrolled($name, $userId = null)
	{
		return $this->enrol($this->examplePasskeys(true), null === $userId ? $this->member : $userId, new SoftwareAuthenticator(-7), $name);
	}

	/**
	 * @param int $userId
	 * @return string[]
	 */
	private function namesOf($userId)
	{
		return array_map(function (Passkey $passkey)
		{
			return $passkey->getName();
		}, $this->examplePasskeys(true)->getPasskeysOf($userId));
	}

	/**
	 * @param string $method
	 * @return array[] the arguments of each call to it
	 */
	private function callsTo($method)
	{
		$arguments = array();

		foreach($this->calls as $call)
		{
			if($call[0] === $method)
			{
				$arguments[] = array_slice($call, 1);
			}
		}

		return $arguments;
	}

	/**
	 * @param string $html
	 * @return array
	 */
	private function optionsIn($html)
	{
		return json_decode(html_entity_decode($this->between($html, "data-passkey-options='", "'"), ENT_QUOTES, 'UTF-8'), true);
	}

	/**
	 * @param string $html
	 * @return string
	 */
	private function ticketIn($html)
	{
		return html_entity_decode($this->between($html, "name='passkey_ticket' value='", "'"), ENT_QUOTES, 'UTF-8');
	}

	/**
	 * @param string $html
	 * @param string $before
	 * @param string $after
	 * @return string
	 */
	private function between($html, $before, $after)
	{
		$start = strpos($html, $before);
		self::assertNotFalse($start, $before.' is not in '.$html);
		$start += strlen($before);

		return (string) substr($html, $start, strpos($html, $after, $start) - $start);
	}

	/**
	 * @param int $userId
	 * @return int the user_join its passkeys are stored under
	 */
	private function joinOf($userId)
	{
		return (int) \e107::getDb()->createQueryBuilder()->select('user_join')->from('user')->where('user_id', $userId)->fetchOne();
	}

	/**
	 * @param bool $available
	 * @param bool $switchedOn
	 * @param string[] $told
	 * @return Passkeys the real service, with each call recorded
	 */
	private function service($available, $switchedOn = true, array $told = array())
	{
		return new \Test\RecordingPasskeys($this->examplePasskeys($available, $switchedOn, $told), $this->calls, $this->refusals);
	}

	/**
	 * @param array $with what differs from a member signed in with a record of this session, who posted nothing
	 * @return PasskeySettings
	 */
	private function settings(array $with = array())
	{
		$with += array(
			'service'        => $this->service(true),
			'userId'         => $this->member,
			'loginName'      => 'pk_settings_member',
			'displayName'    => 'Passkey &amp; Settings',
			'signInToken'    => $this->member.'.'.self::DIGEST.'.handle-one',
			'isLoggedInAs'   => false,
			'post'           => array(),
			'query'          => array(),
			'siteUrl'        => 'https://example.org/',
		);
		$tp = \e107::getParser();

		return new PasskeySettings(
			$with['service'],
			$with['userId'],
			$with['loginName'],
			$with['displayName'],
			SignInToken::parse($with['signInToken']),
			$with['isLoggedInAs'],
			$with['post'],
			$with['query'],
			new PasskeyPages(
				\e107::getCoreTemplate('passkey', null, false),
				self::PAGE,
				$with['siteUrl'],
				'form-token-value',
				function ($markup, array $vars) use ($tp)
				{
					$this->parses++;

					return $tp->parseTemplate($markup, true, null, new \e_vars($vars));
				},
				function ($time)
				{
					return 'at '.$time;
				},
				function ()
				{
					$this->scriptsLoaded++;
				}
			),
			self::SETTINGS,
			self::LOGIN,
			function ($token)
			{
				$this->tokensChecked[] = $token;
				$this->checks[] = 'token';

				return PasskeySettingsTest::TOKEN === $token;
			},
			function ($password)
			{
				$this->passwordsTried[] = $password;
				$this->checks[] = 'password';

				return PasskeySettingsTest::PASSWORD === $password;
			},
			function ($type, $html)
			{
				$this->queued[] = array($type, $html);
			}
		);
	}
}
