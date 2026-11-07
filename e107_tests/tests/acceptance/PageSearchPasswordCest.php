<?php

/**
 * The custom pages search lists no password-protected page to a visitor who has not given its password.
 */
class PageSearchPasswordCest
{
	/** @var string */
	private $marker;

	public function _before(AcceptanceTester $I)
	{
		$this->marker = strtolower(uniqid('pagesearchpw', false));
		$I->haveTheSearchSettingsOpened();
		$I->resetAllCookies();
	}

	public function aPasswordProtectedPageGivesTheSearchNeitherItsTitleNorItsText(AcceptanceTester $I)
	{
		$this->havePage($I, 'password', array('page_password' => 'pw'.$this->marker));
		$this->havePage($I, 'open');

		$this->searchAsAGuest($I);

		$I->see($this->field('open', 'title'));
		$I->dontSeeInSource($this->field('password', 'title'));
		$I->dontSeeInSource($this->field('password', 'text'));
	}

	public function aPasswordProtectedPageGivesTheSearchNoDescription(AcceptanceTester $I)
	{
		$this->havePage($I, 'described', array('page_password' => 'pw'.$this->marker, 'page_metadscr' => $this->field('described', 'description')));
		$this->havePage($I, 'open');

		$this->searchAsAGuest($I);

		$I->see($this->field('open', 'title'));
		$I->dontSeeInSource($this->field('described', 'title'));
		$I->dontSeeInSource($this->field('described', 'description'));
	}

	public function aPasswordOfSpacesStillKeepsThePageOutOfTheSearch(AcceptanceTester $I)
	{
		$this->havePage($I, 'spaces', array('page_password' => ' '));
		$this->havePage($I, 'open');

		$this->searchAsAGuest($I);

		$I->see($this->field('open', 'title'));
		$I->dontSeeInSource($this->field('spaces', 'title'));
		$I->dontSeeInSource($this->field('spaces', 'text'));
	}

	private function searchAsAGuest(AcceptanceTester $I)
	{
		$I->amOnPage('/search.php?q='.$this->marker.'keyword&t=page&r=0');
		$I->seeResponseCodeIs(200);
	}

	/**
	 * @param AcceptanceTester $I
	 * @param string $name
	 * @param array $columns
	 * @return int page_id
	 */
	private function havePage(AcceptanceTester $I, $name, array $columns = array())
	{
		return $I->haveInDatabase('e107_page', \Test\Rows::page(array_merge(array(
			'page_title'     => $this->field($name, 'title'),
			'page_sef'       => $this->field($name, 'sef'),
			'page_text'      => 'Before '.$this->marker.'keyword after '.$this->field($name, 'text').'.',
			'page_author'    => 1,
			'page_datestamp' => time() - 60,
			'page_template'  => 'default',
		), $columns)));
	}

	/**
	 * @param string $name
	 * @param string $field
	 * @return string
	 */
	private function field($name, $field)
	{
		return $this->marker.$name.$field;
	}
}
