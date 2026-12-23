<?php

/**
 * The site search finds the text of a [hide] block only for a member who has posted in the thread and for those who moderate its forum, and the text in front of the block for everybody.
 */
class ForumHiddenTextSearchCest
{
	/** A word that thread A's post hides and thread B's post shows. */
	const WORD = 'quokkavoucher';

	/** @var array */
	private $ids;

	/** @var bool whether a test has turned the site's sorting method from MySQL to PHP */
	private $sortsInPhp = false;

	public function _before(AcceptanceTester $I)
	{
		$I->haveForumPluginInstalled();
		$I->haveUserClass(\Helper\ForumFixture::CLASS_MOD_A, 'fixture_mod_a');
		$I->haveUserClass(\Helper\ForumFixture::CLASS_MOD_B, 'fixture_mod_b');
		$I->haveTheSearchSettingsOpened();

		$this->ids = $I->haveForumStructure();
		$author = $I->haveForumMember('searchauthor');
		$I->haveForumPost('Pelicanfeather [HIDE]The code is '.self::WORD.'[/HIDE] outro', $this->ids['threadA'], $this->ids['forumA'], $author);
		$I->haveForumPost('Anybody may read '.self::WORD, $this->ids['threadB'], $this->ids['forumB'], 1);

		$replier = $I->haveForumMember('searchreplier');
		$I->haveForumPost('My own reply', $this->ids['threadA'], $this->ids['forumA'], $replier);
		$lurker = $I->haveForumMember('searchlurker');
		$I->haveForumPost('A post whose topic is gone', null, $this->ids['forumA'], $lurker);
		$I->haveForumMember('searchmoderator', '253,'.\Helper\ForumFixture::CLASS_MOD_A);
		$I->haveForumMember('searchothermoderator', '253,'.\Helper\ForumFixture::CLASS_MOD_B);

		$I->purgeForumPermCache();
	}

	public function _after(AcceptanceTester $I)
	{
		if($this->sortsInPhp)
		{
			$I->logoutFromForum();
			$I->haveTheSearchSettingsOpened();
			$this->sortIn($I, 'MySQL');
		}

		$I->dropForumProbe();
	}

	/**
	 * @dataProvider readers
	 */
	public function theBlockIsFoundByThoseWhoMayOpenIt(AcceptanceTester $I, \Codeception\Example $reader)
	{
		if($reader['sort'] === 'PHP')
		{
			$this->sortIn($I, 'PHP');
		}

		$I->logoutFromForum();

		if($reader['name'] !== '')
		{
			$I->loginToForum($reader['name']);
		}

		$found = $reader['finds'] ? array($this->ids['threadA'], $this->ids['threadB']) : array($this->ids['threadB']);

		$I->assertSame($found, $this->threadsFound($I, self::WORD));
		$I->assertSame($found, $this->threadsFound($I, 'quokkav*'));
		$I->dontSeeInSource('The code is');

		$I->assertSame(array($this->ids['threadA']), $this->threadsFound($I, 'pelicanfeather'));
		$I->assertSame($reader['finds'] ? array($this->ids['threadA']) : array(), $this->threadsFound($I, '+pelicanfeather +'.self::WORD));
	}

	/**
	 * @return array[]
	 */
	protected function readers()
	{
		$readers = array();

		foreach(array('MySQL', 'PHP') as $sort)
		{
			foreach(array('' => false, 'searchlurker' => false, 'searchothermoderator' => false, 'searchauthor' => true, 'searchreplier' => true, 'searchmoderator' => true) as $name => $finds)
			{
				$readers[] = array('sort' => $sort, 'name' => $name, 'finds' => $finds);
			}
		}

		return $readers;
	}

	public function aThreadWhoseOnlyPostHoldsABlockIsStillFoundByItsName(AcceptanceTester $I)
	{
		$thread = $I->haveForumThread('Narwhalmeeting', $this->ids['forumA'], 1);
		$I->haveForumPost('[hide]Room nine[/hide]', $thread, $this->ids['forumA'], 1);
		$I->logoutFromForum();

		$I->assertSame(array($thread), $this->threadsFound($I, 'Narwhalmeeting'));
		$I->dontSeeInSource('Room nine');
	}

	/**
	 * @example ["MySQL"]
	 * @example ["PHP"]
	 */
	public function aWordThatStandsOnlyInBlocksLooksLikeAWordThatStandsNowhere(AcceptanceTester $I, \Codeception\Example $sort)
	{
		if($sort[0] === 'PHP')
		{
			$this->sortIn($I, 'PHP');
		}

		for($n = 1; $n <= 12; $n++)
		{
			$thread = $I->haveForumThread('Narwhalmeeting '.$n, $this->ids['forumA'], 1);
			$I->haveForumPost('Open part [hide]ottervoucher[/hide]', $thread, $this->ids['forumA'], 1);
		}

		$I->logoutFromForum();
		$I->loginToForum('searchmoderator');
		$I->assertCount(10, $this->threadsFound($I, 'ottervoucher'));

		$I->logoutFromForum();
		$I->loginToForum('searchlurker');
		$I->assertSame(array(), $this->threadsFound($I, 'ottervoucher'));
		$hidden = $this->textOfThePage($I);
		$I->assertSame(array(), $this->threadsFound($I, 'otternowhere'));
		$I->assertSame(str_replace('otternowhere', 'ottervoucher', $this->textOfThePage($I)), $hidden);
	}

	/**
	 * @example ["MySQL"]
	 * @example ["PHP"]
	 */
	public function theResultsStayTheSameWhateverTheBlockHolds(AcceptanceTester $I, \Codeception\Example $sort)
	{
		if($sort[0] === 'PHP')
		{
			$this->sortIn($I, 'PHP');
		}

		$thread = $I->haveForumThread('Narwhalmeeting', $this->ids['forumA'], 1);
		$post = $I->haveForumPost('Walrusfeather [hide]ottervoucher walrusfeather[/hide] and more', $thread, $this->ids['forumA'], 1);
		$I->logoutFromForum();
		$I->loginToForum('searchlurker');
		$pages = array();

		foreach(array('walrusfeather', 'walrusfeather ottervoucher', '+walrusfeather +ottervoucher', '+walrusfeather -ottervoucher', 'narwhalmeeting ottervoucher', 'walrus*') as $words)
		{
			$this->threadsFound($I, $words);
			$pages[$words] = $this->textOfThePage($I);
		}

		$I->assertSame(array($thread), $this->threadsFound($I, 'walrusfeather'));
		$I->updateInDatabase('e107_forum_post', array('post_entry' => 'Walrusfeather [hide]nothing of the kind[/hide] and more'), array('post_id' => $post));

		foreach($pages as $words => $page)
		{
			$this->threadsFound($I, $words);
			$I->assertSame($page, $this->textOfThePage($I), $words);
		}
	}

	/**
	 * @param AcceptanceTester $I
	 * @return string what the results page says, and where its links lead
	 */
	private function textOfThePage(AcceptanceTester $I)
	{
		$page = preg_replace('#<script\b.*?</script>#s', '', $I->grabPageSource());
		preg_match_all("#href='([^']*search\.php[^']*)'#", $page, $links);

		return trim(preg_replace('#\s+#', ' ', strip_tags((string) substr($page, (int) strpos($page, '<body'))))).implode(' ', $links[1]);
	}

	/**
	 * @param AcceptanceTester $I signed in as the administrator
	 * @param string $method MySQL or PHP
	 * @return void
	 */
	private function sortIn(AcceptanceTester $I, $method)
	{
		$I->amOnPage('/e107_admin/search.php?settings');
		$I->fillField('search_sort', $method === 'MySQL' ? '1' : '0');
		$I->click('update_prefs');
		$I->amOnPage('/e107_admin/search.php?settings');
		$I->seeInField('search_sort', $method === 'MySQL' ? '1' : '0');
		$this->sortsInPhp = $method === 'PHP';
	}

	/**
	 * @param AcceptanceTester $I
	 * @param string $word
	 * @return int[] the threads the results link to, in order of id
	 */
	private function threadsFound(AcceptanceTester $I, $word)
	{
		$I->amOnPage('/search.php?'.http_build_query(array('q' => $word, 't' => 'forum', 'r' => 0)));
		preg_match_all("#class='title visit' href='[^']*?(?:/forum/[^/']+/|forum_viewtopic\.php\?id=)(\d+)#", $I->grabPageSource(), $found);
		$threads = array_values(array_unique(array_map('intval', $found[1])));
		sort($threads);

		return $threads;
	}
}
