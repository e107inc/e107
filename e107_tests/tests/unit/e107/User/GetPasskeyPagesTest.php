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
 * e107::getPasskeyPages(): the passkey pages as the site draws them.
 */
class GetPasskeyPagesTest extends \Test\Unit
{
	use \Test\PasskeyFixtures;

	const THEME_PACK = 'core/e107/templates/passkey/ext';

	const PAGE = '/e107/some/page.php?passkey';

	protected function _before()
	{
		$this->havePasskeyTable();
		\e107::coreLan('passkey');
	}

	protected function _after()
	{
		$this->dropPasskeyTable();
	}

	public function testThePagesAreAtTheAddressGiven()
	{
		$pages = \e107::getPasskeyPages(self::PAGE);

		self::assertSame(self::PAGE, $pages->address());
		self::assertSame(self::PAGE.'&rename=3', $pages->address(array('rename' => 3)));
		self::assertStringStartsWith("<form id='passkey-signin' method='post' action='".self::PAGE."' ", $this->signingIn($pages));
	}

	public function testTheFormsCarryTheSessionsToken()
	{
		$html = $this->signingIn(\e107::getPasskeyPages(self::PAGE));

		self::assertSame(1, preg_match("#<input type='hidden' name='e-token' value='([^']+)' />#", $html, $token));
		self::assertTrue(\e107::getSession()->checkFormToken($token[1]));
		self::assertFalse(\e107::getSession()->checkFormToken($token[1].'x'));
	}

	public function testTheCoreTemplateIsDrawnWithTheThemesChangesMergedIn()
	{
		$pack = \e107::getRegistry(self::THEME_PACK);
		\e107::setRegistry(self::THEME_PACK, array('signin' => array('caption' => 'A caption from the theme')));

		try
		{
			$page = \e107::getPasskeyPages(self::PAGE)->signingIn($this->examplePasskeys(true)->beginSignIn(), '/login.php', true, function () { return ''; });

			self::assertSame('A caption from the theme', $page->getCaption());
			self::assertStringContainsString(LAN_PASSKEY_SIGNIN_INTRO, $page->render());
		}
		finally
		{
			\e107::setRegistry(self::THEME_PACK, $pack);
		}
	}

	public function testAnAddressThatIsEmptyOrNotAStringIsRefused()
	{
		self::assertEachRefusedAsAnInvalidArgument(array(
			function () { \e107::getPasskeyPages(null); },
			function () { \e107::getPasskeyPages(''); },
			function () { \e107::getPasskeyPages(array()); },
		));
	}

	/**
	 * @param PasskeyPages $pages
	 * @return string the sign-in form
	 */
	private function signingIn(PasskeyPages $pages)
	{
		return $pages->signingIn($this->examplePasskeys(true)->beginSignIn(), '/login.php', true, function () { return ''; })->render();
	}
}
