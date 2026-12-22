<?php
/**
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 *
 * Covers the Who's Online page, whose counts are concatenated onto their labels in online.php itself.
 */
class onlinePageTest extends \Test\Unit
{
	const MOST_MEMBERS = 7;
	const MOST_GUESTS = 5;
	const SEEDED_MEMBERS = 2;

	/** @var array<string,mixed> the tracking preferences as this test found them, absent ones held as null */
	private $prefState = array();

	protected function _before()
	{
		e107::coreLan('online');

		$config = e107::getConfig();
		$current = $config->getPref();

		foreach(array('track_online', 'antiflood1') as $name)
		{
			$this->prefState[$name] = array_key_exists($name, $current) ? $current[$name] : null;
			$config->set($name, 1);
		}

		$config->save(false, true, false);
	}

	protected function _after()
	{
		$config = e107::getConfig();

		foreach($this->prefState as $name => $value)
		{
			$value === null ? $config->remove($name) : $config->set($name, $value);
		}

		$config->save(false, true, false);
		$this->prefState = array();

		e107::getDb()->truncate('online');
	}

	/**
	 * Puts one member in the online table at each location given, by default more members than the rendering child leaves guests, so each count is a number of its own.
	 *
	 * @param string[]|null $locations
	 */
	private function seedMembersOnline($locations = null)
	{
		$sql = e107::getDb();
		$ip = e107::getIPHandler();

		$sql->truncate('online');

		if($locations === null)
		{
			$locations = array_fill(0, self::SEEDED_MEMBERS, 'online.php');
		}

		foreach(array_values($locations) as $index => $location)
		{
			$i = $index + 1;
			$sql->insert('online', array(
				'online_timestamp' => time(),
				'online_flag'      => 0,
				'online_user_id'   => $i.'.member'.$i,
				'online_ip'        => $ip->ipEncode('203.0.113.'.$i),
				'online_location'  => $location,
				'online_pagecount' => 1,
				'online_active'    => 1,
				'online_agent'     => 'onlinePageTest',
				'online_language'  => 'en',
			));
		}
	}

	/**
	 * Renders online.php in a subprocess against a known site history, running $before at global scope ahead of the page and $after behind it, and fails the test unless the child exits cleanly.
	 *
	 * @param string $before
	 * @param string $after
	 * @return string the rendered page
	 */
	private function renderOnlinePage($before = '', $after = '')
	{
		$php = "chdir('".addslashes(APP_PATH)."'); ";
		$php .= "register_shutdown_function(function() { while(ob_get_level() > 0) { @ob_end_flush(); } }); ";
		$php .= "e107::getConfig('history')->setPref('most_members_online', ".self::MOST_MEMBERS.")";
		$php .= "->setPref('most_guests_online', ".self::MOST_GUESTS.")->setPref('most_online_datestamp', time()); ";
		$php .= $before;
		$php .= "require_once('".addslashes(APP_PATH.'/online.php')."'); ";
		$php .= $after;

		list($output, $status) = $this->runInBootedCli($php);
		$out = implode("\n", $output);

		self::assertSame(0, $status, "The page must run to the end.\n".$out);

		return $out;
	}

	/**
	 * A member's stored location is the address their own request named, so a forum topic address whose page is no number still leaves the page to list them.
	 */
	public function testAForumTopicLocationWhosePageIsNoNumberStillListsTheMember()
	{
		$this->seedMembersOnline(array('/e107_plugins/forum/forum_viewtopic.php?987654321.0.x'));

		$out = $this->renderOnlinePage();

		self::assertStringContainsString(ONLINE_EL13.': "'.CLASSRESTRICTED.'"', $out,
			"The member at the forum location must still be listed.\n".$out);
	}

	/**
	 * Every label on the page used to carry its own trailing space, and the conversion to array language files took them all.
	 *
	 * @see https://github.com/e107inc/e107/issues/6331
	 */
	public function testOnlineCountsAreSpacedFromTheirLabels()
	{
		$out = $this->renderOnlinePage();

		foreach(array('ONLINE_EL1' => 'guests', 'ONLINE_EL2' => 'members') as $lan => $what)
		{
			$label = preg_quote(constant($lan), '/');
			self::assertMatchesRegularExpression("/$label \\d/", $out,
				"The count of $what must be separated from its label.\n".$out);
			self::assertDoesNotMatchRegularExpression("/$label\\d/", $out,
				"The count of $what must not run into its label.\n".$out);
		}

		$total = self::MOST_MEMBERS + self::MOST_GUESTS;
		self::assertStringContainsString(ONLINE_EL8.' '.$total, $out,
			"The most-ever-online total must be separated from its label.\n".$out);
		self::assertStringContainsString(ONLINE_EL2.' '.self::MOST_MEMBERS, $out,
			"The most-members-online count must be separated from its label.\n".$out);
		self::assertStringContainsString(ONLINE_EL1.' '.self::MOST_GUESTS, $out,
			"The most-guests-online count must be separated from its label.\n".$out);
	}

	/**
	 * A theme that prints either token gets the figure its name says. Nothing in the tree reads them, so the page itself proves nothing: the probe stands in for the theme.
	 *
	 * @see https://github.com/e107inc/e107/issues/6522
	 */
	public function testTheMemberAndGuestTokensCarryTheirOwnFigures()
	{
		$this->seedMembersOnline();

		$probe = "@@MEMBERS_TOKEN={ONLINE_TABLE_MEMBERS_ONLINE}@@\n@@GUESTS_TOKEN={ONLINE_TABLE_GUESTS_ONLINE}@@";

		$out = $this->renderOnlinePage(
			'$ONLINE_TABLE_MISC = '.var_export($probe, true).'; ',
			'echo "\n@@COUNTS=", MEMBERS_ONLINE, "/", GUESTS_ONLINE, "@@\n"; ');

		$counts = array();
		self::assertSame(1, preg_match('/@@COUNTS=(\d+)\/(\d+)@@/', $out, $counts),
			"The page never reported the counts the tokens were built from.\n".$out);
		self::assertSame((string) self::SEEDED_MEMBERS, $counts[1],
			"The seeded member rows never reached the count, so the member figure is a constant zero.\n".$out);
		self::assertNotSame($counts[1], $counts[2],
			"The two counts have to differ, or a token carrying the other one's figure would still read correctly.\n".$out);

		self::assertStringContainsString('@@MEMBERS_TOKEN='.ONLINE_EL2.' '.$counts[1].'@@', $out,
			"ONLINE_TABLE_MEMBERS_ONLINE has to carry the member label and the member count.\n".$out);
		self::assertStringContainsString('@@GUESTS_TOKEN='.ONLINE_EL1.' '.$counts[2].'@@', $out,
			"ONLINE_TABLE_GUESTS_ONLINE has to carry the guest label and the guest count.\n".$out);
	}

	/**
	 * A member's stored location is the address their own request named, so the page prints it as a link with no script and as text with no markup.
	 */
	public function testAMembersLocationLinksToNoScriptAndPrintsNoMarkup()
	{
		$this->seedMembersOnline(array('javascript:document.title=7331//news', '/news.php?<b>onlinePageTest'));

		$out = $this->renderOnlinePage();

		self::assertStringContainsString('member1', $out,
			"The member at the script address never reached the page, so nothing below proves anything.\n".$out);
		self::assertDoesNotMatchRegularExpression('/href\s*=\s*([\'"])\s*javascript:/i', $out,
			"A member's location must not link to a script address.\n".$out);
		self::assertStringNotContainsString('<b>onlinePageTest', $out,
			"A member's location must not print as markup.\n".$out);
		self::assertStringContainsString("href='/news.php?&lt;b&gt;onlinePageTest'", $out,
			"A member's location must still link, encoded once.\n".$out);
		self::assertStringContainsString("'>".OTHER.' news?&lt;b&gt;onlinePageTest</a>', $out,
			"A member's location must still print, as text.\n".$out);
	}
}
