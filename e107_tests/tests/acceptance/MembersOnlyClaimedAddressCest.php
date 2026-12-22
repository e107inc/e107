<?php

use Codeception\Example;

/**
 * A site restricted to members opens a page to a guest for its address only when the request gets that page.
 */
class MembersOnlyClaimedAddressCest
{
	use \Test\MembersOnlySite;

	const TITLE = 'Fixture Claimed Address News';

	/** What some rewriting servers name the visitor's address in, and any visitor can send. */
	const ADDRESS_HEADER = 'X-Rewrite-Url';

	/**
	 * @example { "address": "/login.php" }
	 * @example { "address": "/fpw.php" }
	 * @example { "address": "/signup.php" }
	 * @example { "address": "/membersonly.php" }
	 */
	public function aGuestIsSentToSignInFromAPageGivenTheAddressOfASignInPage(AcceptanceTester $I, Example $example)
	{
		$this->askForTheNewsAs($I, $example['address']);

		$this->seeSentToSignIn($I);
	}

	public function aGuestIsSentToSignInFromTheFrontPageGivenTheAddressOfTheSignInPage(AcceptanceTester $I)
	{
		$this->askAs($I, '/login.php', '/index.php');

		$this->seeSentToSignIn($I);
	}

	public function aGuestIsSentToSignInFromAnAddressThatOnlyReadsAsASignInPageOnceCleaned(AcceptanceTester $I)
	{
		$this->askForTheNewsAs($I, "/login\xff.php");

		$this->seeSentToSignIn($I);
	}

	/**
	 * @example { "address": "/contact.php", "page": "/index.php?route=news/list/items" }
	 * @example { "address": "/guide/contact.php", "page": "/index.php?route=news/list/items" }
	 * @example { "address": "/contact.php", "page": "/index.php" }
	 * @example { "address": "/contact.php/", "page": "/index.php" }
	 * @example { "address": "/contact.phpx", "page": "/index.php" }
	 */
	public function aGuestIsSentToSignInFromAPageGivenTheAddressOfAnException(AcceptanceTester $I, Example $example)
	{
		$I->haveSitePrefUntilAfter('membersonly_exceptions', array('contact.php'));

		$this->askAs($I, $example['address'], $example['page']);

		$this->seeSentToSignIn($I);
	}

	/**
	 * @example { "exception": "news", "address": "/news.php", "page": "/news.php" }
	 * @example { "exception": "news", "address": "/news", "page": "/index.php" }
	 * @example { "exception": "index.php", "address": "/index.php", "page": "/index.php?route=news/list/items" }
	 */
	public function anExceptionStillAnswersAGuest(AcceptanceTester $I, Example $example)
	{
		$I->haveSitePrefUntilAfter('membersonly_exceptions', array($example['exception']));

		$this->askAs($I, $example['address'], $example['page']);

		$I->seeResponseCodeIs(200);
		$I->seeInSource(self::TITLE);
	}

	/**
	 * @example { "address": "/login.php" }
	 * @example { "address": "/fpw.php" }
	 * @example { "address": "/signup.php" }
	 * @example { "address": "/membersonly.php" }
	 */
	public function theSignInPagesStillAnswerAGuest(AcceptanceTester $I, Example $example)
	{
		$I->amOnPage($example['address']);

		$I->seeResponseCodeIs(200);
	}

	private function askForTheNewsAs(AcceptanceTester $I, $address)
	{
		$this->askAs($I, $address, '/index.php?route=news/list/items');
	}

	private function askAs(AcceptanceTester $I, $address, $page)
	{
		$I->haveHttpHeader(self::ADDRESS_HEADER, $address);
		$I->amOnPage($page);
		$I->deleteHeader(self::ADDRESS_HEADER);
	}
}
