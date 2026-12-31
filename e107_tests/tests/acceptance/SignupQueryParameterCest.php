<?php

use Codeception\Example;

/**
 * A query parameter in name=value form, such as a language switch's elan=, is not a signup action and answers no question for the visitor.
 */
class SignupQueryParameterCest
{
	const FORM = '#signupform';

	const COPPA_QUESTION = 'input[name=newver]';

	const PENDING_CODE = '5187c0de5187c0de5187c0de5187c0de';

	public function _before(AcceptanceTester $I)
	{
		$I->haveSitePrefUntilAfter('user_reg', 1);
		$I->haveSitePrefUntilAfter('user_reg_veri', 1);
		$I->haveSitePrefUntilAfter('auth_method', 'e107');
		$I->haveSitePrefUntilAfter('use_coppa', 0);
	}

	public function _after(AcceptanceTester $I)
	{
		$I->restoreSitePrefs();
	}

	/**
	 * @example {"query": "elan=en"}
	 * @example {"query": "utm_source=newsletter"}
	 * @example {"query": "stage1&elan=en"}
	 */
	public function aQueryParameterLeavesTheSignupFormInPlace(AcceptanceTester $I, Example $example)
	{
		$I->wantTo('see the signup form when its address carries a query parameter');

		$I->amOnPage('/signup.php?' . $example['query']);

		$I->seeElement(self::FORM);
	}

	/**
	 * @example {"query": "elan=en"}
	 * @example {"query": "utm_source=backstage"}
	 */
	public function aQueryParameterLeavesTheAgeQuestionInPlace(AcceptanceTester $I, Example $example)
	{
		$I->wantTo('be asked my age first when the signup address carries a query parameter');

		$I->haveSitePrefUntilAfter('use_coppa', 1);
		$I->amOnPage('/signup.php?' . $example['query']);

		$I->seeElement(self::COPPA_QUESTION);
		$I->dontSeeElement(self::FORM);
	}

	public function aQueryParameterDoesNotStandInForAnAnswerToTheAgeQuestion(AcceptanceTester $I)
	{
		$I->wantTo('not reach the signup form past the age question by adding a query parameter');

		$I->haveSitePrefUntilAfter('use_coppa', 1);
		$I->amOnPage('/signup.php?stage1&elan=en');

		$I->dontSeeElement(self::FORM);
	}

	/**
	 * @example {"query": "resend"}
	 * @example {"query": "resend&elan=en"}
	 */
	public function theResendAddressStillShowsTheResendForm(AcceptanceTester $I, Example $example)
	{
		$I->wantTo('still reach the form that sends my activation email again');

		$I->amOnPage('/signup.php?' . $example['query']);

		$I->seeElement('input[name=resend_email]');
		$I->dontSeeElement(self::FORM);
	}

	public function anActivationLinkWithAStrayEqualsSignIsStillCalledInvalid(AcceptanceTester $I)
	{
		$I->wantTo('be told that my activation link is damaged rather than be offered the signup form');

		$id = $I->haveMember('signupquerypending', 'signup-query-password', array(
			'user_ban'   => 2,
			'user_sess'  => self::PENDING_CODE,
			'user_class' => '',
		));

		$I->resetAllCookies();
		$I->amOnPage('/signup.php?activate.'.$id.'.'.self::PENDING_CODE.'=');

		$I->see('Invalid URL');
		$I->dontSeeElement(self::FORM);
	}
}
