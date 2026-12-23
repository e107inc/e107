<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

/**
 * What a feed prints around its texts: addresses, attributes, the site's own details and the feed's name stay in their places whatever they hold.
 */
class rssMarkupTest extends \Codeception\Test\Unit
{
	use \Test\BootedCli;

	const MARK = '@@feed@@';

	const ODD = 'https://example.test/x?a=1&amp;b=2"\' data-x="1" <x-y>';

	protected function _after()
	{
		e107::getDb()->delete('news', "news_title = 'rssMarkupTest'");
	}

	/**
	 * @dataProvider formats
	 * @param int $type the feed format, as rss.php's type parameter
	 */
	public function testAnItemsAddressesStayInTheirPlaces($type)
	{
		$item = array_fill_keys(array('link', 'category_link', 'comment', 'enc_url', 'enc_leng', 'enc_type'), self::ODD);
		$feed = $this->read($this->feedOf($type, $item));

		$this->assertHoldsNothingOfTheOddAddress($feed);

		self::assertSame(array(html_entity_decode(self::ODD, ENT_QUOTES, 'UTF-8')), $this->linksOfTheItem($feed));
	}

	/**
	 * @dataProvider formats
	 * @param int $type
	 */
	public function testAnApostropheEncodedForXmlStaysAnApostrophe($type)
	{
		$feed = $this->read($this->feedOf($type, array('link' => 'https://example.test/x?q=o&apos;brien')));

		self::assertSame(array("https://example.test/x?q=o'brien"), $this->linksOfTheItem($feed));
	}

	/**
	 * @dataProvider formats
	 * @param int $type
	 */
	public function testAnAddressThatIsOneCdataSectionReadsAsWhatIsInIt($type)
	{
		$address = 'https://example.test/x[1]?a=1&b="2"';
		$parts = 'https://example.test/x]]><x-y data-x="1"/><![CDATA[y';
		$links = array(
			"\n <![CDATA[".$address."]]> \n"                        => $address,
			'https://example.test/<![CDATA[x.php?a=1&b=2]]>'        => 'https://example.test/x.php?a=1&b=2',
			'<![CDATA[https://example.test/x?q=caf&eacute;&amp;]]>' => 'https://example.test/x?q=caf&eacute;&amp;',
			'<![CDATA['.$address                                    => '<![CDATA['.$address,
			$address.']]>'                                          => $address.']]>',
			'<![CDATA['.$parts.']]>'                                => '<![CDATA['.$parts.']]>',
		);

		foreach($links as $handedIn => $read)
		{
			$feed = $this->read($this->feedOf($type, array('link' => $handedIn)));

			$this->assertHoldsNothingOfTheOddAddress($feed);
			self::assertSame(array($read), $this->linksOfTheItem($feed));
		}
	}

	/**
	 * @dataProvider formats
	 * @param int $type
	 */
	public function testAnOrdinaryAddressIsPrintedAsItIsHandedIn($type)
	{
		$address = 'https://example.test/x.php?a=1&amp;b=%22%C3%BC';
		$feed = $this->feedOf($type, array('link' => $address, 'category_link' => $address, 'comment' => $address));

		self::assertGreaterThanOrEqual(1, substr_count($feed, $address), $feed);
		self::assertStringNotContainsString('&amp;amp;', $feed);
	}

	public function testTheAttributesOfAnItemsMediaKeepTheirQuotes()
	{
		$media = array(array('media:content' => array('url' => 'x&quot; data-x=&quot;1', 'medium' => 'image', 'value' => array('media:title' => array('type' => "h' data-x='1", 'value' => 'a.jpg')))));
		$feed = $this->read($this->feedOf(2, array('media' => $media)));

		$this->assertHoldsNothingOfTheOddAddress($feed);
		self::assertSame('x" data-x="1', $feed->evaluate("string(//*[local-name()='content']/@url)"));
		self::assertSame("h' data-x='1", $feed->evaluate("string(//*[local-name()='content']/*[local-name()='title']/@type)"));
	}

	public function testTheAddressesOfANewsItemsPictureAndVideoStayInOneAttribute()
	{
		$row = \Test\Rows::publishedNews('rssMarkupTest', array('news_datestamp' => time() - 1, 'news_thumbnail' => '{e_MEDIA_IMAGE}x" data-x="1" a=".jpg,y" data-x="1.youtube'));
		self::assertNotEmpty(e107::getDb()->insert('news', $row));

		$feed = $this->read($this->served(2, "e107::getConfig()->set('rss_shownewsimage', 1); ", 0));

		$this->assertHoldsNothingOfTheOddAddress($feed);
		self::assertSame(2, $feed->query("//*[(local-name()='content' or local-name()='player') and contains(@url, '\" data-x=')]")->length, $feed->document->saveXML());
	}

	/**
	 * @dataProvider formatsAndTheElementsThatHoldAnAddressOfTheSite
	 * @param int $type
	 * @param string[] $elements
	 */
	public function testTheSitesDetailsAndTheFeedsNameArePrintedAsText($type, array $elements)
	{
		$php = "foreach(array('siteadmin', 'sitedescription') as \$name) { e107::getConfig()->set(\$name, 'A <x-y data-x=\"1\">b</x-y> & c'); } \$rss->contentType = 'News --><x-y data-x=\"1\"/><!-- today'; ";
		$php .= "e107::getConfig()->set('siteurl', ".var_export(html_entity_decode(self::ODD, ENT_QUOTES, 'UTF-8'), true).")->set('sitebutton', '{e_MEDIA_IMAGE}s&data-x=<x-y>.png'); ";
		$feed = $this->read($this->feedOf($type, array(), $php));

		$this->assertHoldsNothingOfTheOddAddress($feed);

		foreach($elements as $element)
		{
			self::assertGreaterThan(0, $feed->query("//*[local-name()='".$element."' and contains(., 'data-x=')]")->length, $element);
		}
	}

	public function testAnAtomFeedsSubtitleReadsAsTheDescriptionDoes()
	{
		$feed = $this->read($this->feedOf(4, array(), "e107::getConfig()->set('sitedescription', '<b>5 &lt; 6</b> & C:&#092;x'); "));

		self::assertSame('5 < 6 & C:\\x', $feed->evaluate("string(//*[local-name()='subtitle'])"));
	}

	/**
	 * @return array
	 */
	public function formatsAndTheElementsThatHoldAnAddressOfTheSite()
	{
		return array('RSS 0.92' => array(1, array('link')), 'RSS 2.0' => array(2, array('link', 'url')), 'RDF' => array(3, array('link')), 'Atom' => array(4, array('id', 'logo')));
	}

	/**
	 * @return array
	 */
	public function formats()
	{
		return array('RSS 0.92' => array(1), 'RSS 2.0' => array(2), 'RDF' => array(3), 'Atom' => array(4));
	}

	/**
	 * @param DOMXPath $feed
	 * @return string[]
	 */
	private function linksOfTheItem(DOMXPath $feed)
	{
		$links = array();

		foreach($feed->query("//*[local-name()='item' or local-name()='entry']/*[local-name()='link']") as $link)
		{
			$links[] = $link->getAttribute('href') ?: $link->textContent;
		}

		return $links;
	}

	private function assertHoldsNothingOfTheOddAddress(DOMXPath $feed)
	{
		self::assertSame(0, $feed->query('//@data-x')->length, $feed->document->saveXML());
		self::assertSame(0, $feed->query("//*[local-name()='x-y']")->length, $feed->document->saveXML());
	}

	/**
	 * @param int $type
	 * @param array $item what a plugin hands in for one item
	 * @param string $php runs before the feed is written, with the writer in $rss
	 * @return string the feed that holds this one item
	 */
	private function feedOf($type, array $item, $php = '')
	{
		$item += array('title' => 'Title', 'description' => 'Text', 'author' => 'Somebody', 'category_name' => 'Category', 'pubdate' => 1);

		return $this->served(2, '', 1, "\$class = new ReflectionClass('rssCreate'); \$rss = \$class->newInstanceWithoutConstructor(); \$rss->rssType = ".(int) $type."; \$rss->contentType = 'News'; ".
			'$rss->rssItems = array('.var_export($item, true).' + rssCreate::ITEM); '.$php."echo '".self::MARK."'; \$rss->buildRss('News'); ");
	}

	/**
	 * @param int $type the format of the site's news feed
	 * @param string $before PHP that runs before rss.php
	 * @param int $which 0 for the news feed itself, 1 for what $after writes behind the mark
	 * @param string $after PHP that runs after it
	 * @return string
	 */
	private function served($type, $before, $which, $after = '')
	{
		$php = $before."echo '".self::MARK."'; require(e_PLUGIN.'rss_menu/rss.php'); ".$after;
		$get = array('cat' => 'news', 'type' => (string) $type, 'topic' => '');
		$installed = "error_reporting(E_ALL); \$_GET = ".var_export($get, true)."; e107::getConfig()->setPref('plug_installed/rss_menu', '1.4'); ";
		list($output, $status) = $this->runInBootedCliDefining(array('e_QUERY' => http_build_query($get), 'e_MOD_REWRITE_MEDIA' => true, 'SITEBUTTON' => 'http://example.test/s&data-x=<x-y>.png'), $installed.$php);
		$printed = implode("\n", $output);

		self::assertSame(0, $status, $printed);
		self::assertSame($which + 1, preg_match_all('/'.self::MARK.'.*?(<\?xml.*?<\/(?:rss|rdf:RDF|feed)>)/s', $printed, $feeds), $printed);

		return $feeds[1][$which];
	}

	/**
	 * @param string $feed
	 * @return DOMXPath
	 */
	private function read($feed)
	{
		$document = new DOMDocument();
		self::assertTrue(@$document->loadXML($feed), "the feed is not well-formed XML:\n".$feed);

		return new DOMXPath($document);
	}
}
