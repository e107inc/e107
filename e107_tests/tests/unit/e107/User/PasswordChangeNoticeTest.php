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

/**
 * What a member whose password changed is told about the passkeys their account also has.
 */
class PasswordChangeNoticeTest extends \Test\Unit
{
	use \Test\MemberRows;
	use \Test\PasskeyFixtures;

	const JOINED = 1600000000;

	const HREF = "/e107/index.php?passkeys&x='<b>";

	/** @var int */
	private $member;

	protected function _before()
	{
		$this->havePasskeyTable();
		\e107::coreLan('passkey');
		$this->member = $this->haveMemberNamed('Password Notice', 'pk_password_notice', self::JOINED);
	}

	protected function _after()
	{
		$this->dropPasskeyTable();
		$this->dropMemberRows();
	}

	public function testAnAccountWithoutPasskeysIsToldNothing()
	{
		$this->plantPasskey($this->haveMemberNamed('Password Notice Other', 'pk_password_notice_other', self::JOINED), self::JOINED);

		self::assertSame('', $this->notice(true)->render($this->member, self::HREF));
	}

	public function testOnePasskeyIsNamedWithTheWayToReviewIt()
	{
		$this->plantPasskey($this->member, self::JOINED);

		self::assertSame("<div class='passkey-password-notice'>Your account also has a passkey. If you changed your password because someone else may have got in, review it: <a href='/e107/index.php?passkeys&amp;x=&#039;&lt;b&gt;'>".LAN_PASSKEY_MANAGE.'</a></div>', $this->notice(true)->render($this->member, self::HREF));
	}

	public function testMoreThanOneAreCounted()
	{
		$this->plantPasskey($this->member, self::JOINED);
		$this->plantPasskey($this->member, self::JOINED);

		self::assertStringContainsString('Your account also has 2 passkeys. If you changed your password because someone else may have got in, review them: <a ', $this->notice(true)->render($this->member, self::HREF));
	}

	public function testAnAccountThatAlwaysAsksForAPasskeyIsToldItsNewPasswordAloneDoesNotSignItIn()
	{
		$this->plantPasskey($this->member, self::JOINED, array('passkey_required' => 1));

		self::assertSame("<div class='passkey-password-notice'>Your account also has a passkey and always asks for it: your new password alone does not sign you in. If you changed your password because someone else may have got in, review it: <a href='/e107/index.php?passkeys&amp;x=&#039;&lt;b&gt;'>".LAN_PASSKEY_MANAGE.'</a></div>', $this->notice(true)->render($this->member, self::HREF));

		$this->plantPasskey($this->member, self::JOINED);

		self::assertStringContainsString('Your account also has 2 passkeys, and it always asks for one of them: your new password alone does not sign you in. If you changed your password because someone else may have got in, review them: <a ', $this->notice(true)->render($this->member, self::HREF));
	}

	public function testWhenWhetherTheAccountAlwaysAsksCannotBeReadTheNoticeSaysNothingOfIt()
	{
		$this->plantPasskey($this->member, self::JOINED, array('passkey_required' => 1));
		$calls = array();
		$refusals = array('isRequiredFor' => new \e107\Passkey\Refusal('storage'));
		$passkeys = new \Test\RecordingPasskeys($this->examplePasskeys(true), $calls, $refusals);

		self::assertStringStartsWith("<div class='passkey-password-notice'>Your account also has a passkey. If you changed", (new PasswordChangeNotice($passkeys, \e107::getCoreTemplate('passkey', 'password_changed', false)))->render($this->member, self::HREF));
		self::assertSame(array(array('isRequiredFor', $this->member)), array_values(array_filter($calls, function (array $call) { return 'isRequiredFor' === $call[0]; })));
	}

	public function testTheTextsAndTheWrapperComeFromTheTemplate()
	{
		$this->plantPasskey($this->member, self::JOINED);
		$template = array('one' => '[x] key, [y]', 'many' => '[x] keys, [y]', 'required_one' => '[x] asking key, [y]', 'required_many' => '[x] asking keys, [y]', 'link' => '<i>see</i>', 'wrapper' => '<p>{---}</p>');

		self::assertSame("<p>1 key, <a href='/passkeys'><i>see</i></a></p>", (new PasswordChangeNotice($this->examplePasskeys(true), $template))->render($this->member, '/passkeys'));

		$this->examplePasskeys(true)->requireFor($this->member);

		self::assertSame("<p>1 asking key, <a href='/passkeys'><i>see</i></a></p>", (new PasswordChangeNotice($this->examplePasskeys(true), $template))->render($this->member, '/passkeys'));
	}

	public function testWithTheSwitchOffNothingIsSaid()
	{
		$this->plantPasskey($this->member, self::JOINED);

		self::assertSame('', $this->notice(false)->render($this->member, self::HREF));
	}

	public function testWithoutThePasskeyTableNothingIsSaid()
	{
		$this->dropPasskeyTable();

		self::assertSame('', $this->notice(true)->render($this->member, self::HREF));
	}

	public function testWronglyTypedArgumentsAreRefused()
	{
		$passkeys = $this->examplePasskeys(true);
		$template = \e107::getCoreTemplate('passkey', 'password_changed', false);
		$calls = array(
			function () { $this->notice(true)->render((string) $this->member, self::HREF); },
			function () { $this->notice(true)->render($this->member, null); },
		);

		foreach(array_keys($template) as $key)
		{
			$without = $template;
			unset($without[$key]);
			$wrong = array($key => 1) + $template;
			$calls[] = function () use ($passkeys, $without) { new PasswordChangeNotice($passkeys, $without); };
			$calls[] = function () use ($passkeys, $wrong) { new PasswordChangeNotice($passkeys, $wrong); };
		}

		self::assertEachRefusedAsAnInvalidArgument($calls);
	}

	/**
	 * @param bool $switchedOn
	 * @return PasswordChangeNotice drawn from the core passkey template
	 */
	private function notice($switchedOn)
	{
		return new PasswordChangeNotice($this->examplePasskeys(true, $switchedOn), \e107::getCoreTemplate('passkey', 'password_changed', false));
	}
}
