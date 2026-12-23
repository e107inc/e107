<?php

/**
 * Pages that start with $_E107['minimal'] load no language files; they answer somebody who is signed in like a visitor.
 */
class SignedInReducedStartCest
{
	const PASSWORD = 'CorrectHorse1';
	const PARSER = '/e107_plugins/tinymce4/plugins/e107/parser.php';

	/** @var string */
	private $name;

	public function _before(AcceptanceTester $I)
	{
		$this->name = 'reduced'.uniqid();
	}

	public function aMemberIsAnswered(AcceptanceTester $I)
	{
		$I->haveMember($this->name, self::PASSWORD);
		$I->loginAsMember($this->name, self::PASSWORD);

		$this->seePictureAndScript($I);
		$I->sendPostRequest(self::PARSER, array('mode' => 'tohtml', 'content' => '[b]bold[/b]', 'e-token' => $this->grabToken($I)));
		$I->seeResponseCodeIs(403);
	}

	public function aMainAdministratorIsAnswered(AcceptanceTester $I)
	{
		$id = $I->loginAsDelegatedAdmin($this->name, '0.');

		$this->seePictureAndScript($I);
		$token = $this->grabToken($I);

		$I->sendPostRequest(self::PARSER, array('mode' => 'tohtml', 'content' => '[b]bold[/b]', 'e-token' => $token));
		$I->seeInSource('bold</strong>');
		$I->sendPostRequest(self::PARSER, array('mode' => 'tobbcode', 'content' => '<p>bold</p>', 'e-token' => $token));
		$I->seeInSource('[html]<p>bold</p>[/html]');

		$I->updateInDatabase('e107_user', array('user_ban' => 4), array('user_id' => $id));
		$this->seePictureAndScript($I);
	}

	/**
	 * @param AcceptanceTester $I
	 * @return void
	 */
	private function seePictureAndScript(AcceptanceTester $I)
	{
		foreach(array('/e107_images/thumb.php?e107_images/logo.png+10', '/e107_web/js/e_jslib.php') as $page)
		{
			$I->amOnPage($page);
			$I->seeResponseCodeIs(200);
			$I->dontSeeInSource('Fatal error');
		}
	}

	/**
	 * @param AcceptanceTester $I
	 * @return string
	 */
	private function grabToken(AcceptanceTester $I)
	{
		$I->amOnPage('/usersettings.php');

		return $I->grabValueFrom('input[name=e-token]');
	}
}
