<?php

/**
 * A quote in a feed's own link or in an entry's category stays inside its attribute.
 */
class FeedAttributeCest
{
	public function _before(AcceptanceTester $I)
	{
		$I->havePluginInstalled('rss_menu');
	}

	public function _after(AcceptanceTester $I)
	{
		$I->dropForumProbe();
		$I->dropPluginProbe();
	}

	public function theRequestedTopicStaysInTheAtomSelfLink(AcceptanceTester $I)
	{
		$this->seeTopicInsideSelfLink($I, 4);
	}

	public function theRequestedTopicStaysInTheRss2SelfLink(AcceptanceTester $I)
	{
		$this->seeTopicInsideSelfLink($I, 2);
	}

	/**
	 * @param AcceptanceTester $I
	 * @param int $type the feed format rss.php builds: 2 for RSS 2.0, 4 for Atom
	 */
	private function seeTopicInsideSelfLink(AcceptanceTester $I, $type)
	{
		$I->haveForumPluginInstalled();
		$ids = $I->haveForumStructure();
		$this->haveFeed($I, 'forumtopic', 'forum', '*');
		$I->purgeForumPermCache();

		foreach(array("'", '"') as $quote)
		{
			$link = $this->selfLinkIn($I, $ids['threadA'].$quote.' data-x='.$quote.'1', $type);

			$I->assertFalse($link->hasAttribute('data-x'));
			$I->assertStringContainsString('data-x=', $link->getAttribute('href'));
		}
	}

	public function anOrdinaryTopicKeepsItsSelfLink(AcceptanceTester $I)
	{
		$I->haveForumPluginInstalled();
		$ids = $I->haveForumStructure();
		$this->haveFeed($I, 'forumtopic', 'forum', '*');
		$I->purgeForumPermCache();

		foreach(array(2 => '/rss/', 4 => '/atom/') as $type => $address)
		{
			$I->assertStringEndsWith($address.$ids['threadA'], $this->selfLinkIn($I, $ids['threadA'], $type)->getAttribute('href'));
		}
	}

	public function anApostropheInACategoryStaysInItsTerm(AcceptanceTester $I)
	{
		$category = $I->haveInDatabase('e107_news_category', array(
			'category_name' => 'What&#039;s New', 'category_sef' => 'whats-new', 'category_meta_description' => '',
			'category_meta_keywords' => '', 'category_manager' => 254, 'category_icon' => '', 'category_order' => 9,
		));
		$I->haveInDatabase('e107_news', array(
			'news_title' => 'Item', 'news_sef' => 'item', 'news_body' => 'Body', 'news_extended' => '', 'news_meta_title' => '',
			'news_meta_keywords' => '', 'news_meta_description' => '', 'news_meta_robots' => '', 'news_datestamp' => time() - 60,
			'news_modified' => 0, 'news_author' => 1, 'news_category' => $category, 'news_allow_comments' => 0, 'news_start' => 0,
			'news_end' => 0, 'news_class' => '0', 'news_render_type' => '0', 'news_comment_total' => 0, 'news_summary' => '',
			'news_thumbnail' => '', 'news_sticky' => 0,
		));
		$this->haveFeed($I, 'news', 'news', (string) $category);

		$terms = array();
		foreach($this->elementsIn($I, 'news', $category, 4, 'category') as $element)
		{
			$terms[] = $element->getAttribute('term');
		}

		$I->assertContains("What's New", $terms);
	}

	private function haveFeed(AcceptanceTester $I, $url, $path, $topic)
	{
		$I->haveInDatabase('e107_rss', array(
			'rss_name' => 'Fixture', 'rss_url' => $url, 'rss_topicid' => $topic, 'rss_path' => $path, 'rss_text' => 'fixture',
			'rss_datestamp' => time(), 'rss_class' => 0, 'rss_limit' => 10,
		));
	}

	private function selfLinkIn(AcceptanceTester $I, $topic, $type)
	{
		foreach($this->elementsIn($I, 'forumtopic', $topic, $type, 'link') as $link)
		{
			if($link->getAttribute('rel') === 'self')
			{
				return $link;
			}
		}

		$I->fail('The feed has no self link');
	}

	/**
	 * @param AcceptanceTester $I
	 * @param string $url the feed's rss_url
	 * @param string|int $topic
	 * @param int $type
	 * @param string $element
	 * @return DOMNodeList the feed's elements of that name, as a guest gets them
	 */
	private function elementsIn(AcceptanceTester $I, $url, $topic, $type, $element)
	{
		$I->resetAllCookies();
		$I->amOnPage('/e107_plugins/rss_menu/rss.php?cat='.$url.'&type='.$type.'&topic='.rawurlencode($topic));

		$feed = new DOMDocument();
		$I->assertTrue($feed->loadXML(trim($I->grabPageSource())));

		return $feed->getElementsByTagNameNS('*', $element);
	}
}
