<?php

/**
 * A custom page the visitor may not read keeps its custom meta title, description, keywords and images out of the head of its refusal.
 */
class PageRefusedHeadCest
{
	const MEMBERS = 253;

	const ADMINS = 254;

	/** @var string */
	private $marker;

	public function _before(AcceptanceTester $I)
	{
		$this->marker = strtolower(uniqid('refusedhead', false));
		$I->resetAllCookies();
	}

	public function aMembersOnlyPageKeepsItsHeadFromAGuest(AcceptanceTester $I)
	{
		$this->seeOnlyThePlainTitle($I, 'members', array('page_class' => self::MEMBERS));
	}

	public function anAdminOnlyPageKeepsItsHeadFromAGuest(AcceptanceTester $I)
	{
		$this->seeOnlyThePlainTitle($I, 'admins', array('page_class' => self::ADMINS));
	}

	public function aPasswordProtectedPageKeepsItsHeadFromAVisitorWithoutThePassword(AcceptanceTester $I)
	{
		$this->seeOnlyThePlainTitle($I, 'password', array('page_password' => 'pw'.$this->marker));
		$I->seeElement('#pwform');
	}

	public function aMembersOnlyPageHandsTheThemeNoDescriptionAsItsContentTitle(AcceptanceTester $I)
	{
		$this->seeOnlyThePlainTitle($I, 'contenttitle', array('page_class' => self::MEMBERS, 'page_title' => $this->field('contenttitle', 'title').'{---TITLE---}'));
	}

	public function aMembersOnlyPageKeepsItsMetaImageFromAGuest(AcceptanceTester $I)
	{
		$this->seeOnlyThePlainTitle($I, 'metaonly', array('page_class' => self::MEMBERS, 'page_text' => $this->field('metaonly', 'text')));
	}

	public function aMembersOnlyPageKeepsItsMenuImageFromAGuest(AcceptanceTester $I)
	{
		$this->seeOnlyThePlainTitle($I, 'menuonly', array('page_class' => self::MEMBERS, 'page_text' => $this->field('menuonly', 'text'), 'page_metaimage' => ''));
	}

	public function aPageTheVisitorMayReadStillCarriesItsHead(AcceptanceTester $I)
	{
		$I->amOnPage('/page.php?id='.$this->havePage($I, 'public', array()));

		$I->see($this->field('public', 'text'));
		$I->seeInTitle($this->field('public', 'metatitle'));
		$I->seeElement('meta[name="description"][content="'.$this->field('public', 'description').'"]');
		$I->seeElement('meta[name="keywords"][content*="'.$this->field('public', 'keyword').'"]');
		$I->seeElement('meta[property="og:image"][content*="'.$this->field('public', 'body').'"]');
	}

	public function aPageTheVisitorMayReadOffersItsMetaImageWhenItsBodyHasNone(AcceptanceTester $I)
	{
		$I->amOnPage('/page.php?id='.$this->havePage($I, 'metapublic', array('page_text' => $this->field('metapublic', 'text'))));

		$I->seeElement('meta[property="og:image"][content*="'.$this->field('metapublic', 'metaimage').'"]');
	}

	public function aPageTheVisitorMayReadOffersItsMenuImageWhenItHasNoOther(AcceptanceTester $I)
	{
		$I->amOnPage('/page.php?id='.$this->havePage($I, 'menupublic', array('page_text' => $this->field('menupublic', 'text'), 'page_metaimage' => '')));

		$I->seeElement('meta[property="og:image"][content*="'.$this->field('menupublic', 'menuimage').'"]');
	}

	/**
	 * Opens a page planted with $columns as a visitor it refuses and checks its head.
	 *
	 * @param AcceptanceTester $I
	 * @param string $name
	 * @param array $columns
	 * @return void
	 */
	private function seeOnlyThePlainTitle(AcceptanceTester $I, $name, array $columns)
	{
		$I->amOnPage('/page.php?id='.$this->havePage($I, $name, $columns));

		$I->dontSee($this->field($name, 'text'));
		$I->seeInTitle($this->field($name, 'title'));

		foreach(array('metatitle', 'description', 'keyword', 'metaimage', 'menuimage', 'body') as $field)
		{
			$I->dontSeeInSource($this->field($name, $field));
		}
	}

	/**
	 * @param AcceptanceTester $I
	 * @param string $name
	 * @param array $columns page columns that differ from a page everybody can read
	 * @return int page_id
	 */
	private function havePage(AcceptanceTester $I, $name, array $columns)
	{
		return $I->haveInDatabase('e107_page', \Test\Rows::page(array_merge(array(
			'page_title'     => $this->field($name, 'title'),
			'page_sef'       => $this->field($name, 'sef'),
			'page_text'      => '[img]{e_MEDIA_IMAGE}'.$this->field($name, 'body').'.png[/img] '.$this->field($name, 'text'),
			'page_author'    => 1,
			'page_datestamp' => time(),
			'page_template'  => 'default',
			'page_metatitle' => $this->field($name, 'metatitle'),
			'page_metadscr'  => $this->field($name, 'description'),
			'page_metakeys'  => $this->field($name, 'keyword'),
			'page_metaimage' => '{e_MEDIA_IMAGE}'.$this->field($name, 'metaimage').'.png',
			'menu_image'     => '{e_MEDIA_IMAGE}'.$this->field($name, 'menuimage').'.png',
		), $columns)));
	}

	/**
	 * @param string $name
	 * @param string $field
	 * @return string the value this test plants in $field of page $name
	 */
	private function field($name, $field)
	{
		return $this->marker.$name.$field;
	}
}
