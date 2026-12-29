<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

/**
 * Covers the icon that a topic wears in the forum's topic list and in {TOPIC_ICON}.
 *
 * @group plugins
 */
class forum_topicIconTest extends \Codeception\Test\Unit
{

	use \Test\BootedCli;

	const ICONS = 'PROBE-ICONS';

	/**
	 * @return array[] the topic's replies, whether the member has read it, and the icon it wears where the theme has one for a topic without replies
	 */
	public function topics()
	{
		return array(
			'unread, no replies' => array(0, false, 'PROBE-NEW'),
			'read, no replies'   => array(0, true, 'PROBE-NO-REPLIES'),
			'unread, a reply'    => array(1, false, 'PROBE-NEW'),
			'read, a reply'      => array(1, true, 'PROBE-NO-NEW'),
			'unread, popular'    => array(10, false, 'PROBE-NEW-POPULAR'),
			'read, popular'      => array(10, true, 'PROBE-NO-NEW-POPULAR'),
		);
	}

	/**
	 * @dataProvider topics
	 * @param int $replies
	 * @param bool $isRead
	 * @param string $icon
	 */
	public function testATopicWithoutRepliesWearsTheNewIconUntilItIsRead($replies, $isRead, $icon)
	{
		$probe = "e107::getConfig()->setPref('plug_installed/forum', '2.0'); ";
		$probe .= "require_once(e_PLUGIN.'forum/forum_class.php'); ";
		$probe .= "\$GLOBALS['forum'] = new e107forum(); ";
		$probe .= "e107::getInstance()->currentUser['user_plugin_forum_viewed'] = '".($isRead ? 7 : '')."'; ";
		$probe .= "\$topic = array('thread_id' => 7, 'thread_sticky' => 0, 'thread_active' => 1, 'thread_lastpost' => 1, 'thread_total_replies' => ".$replies."); ";
		$probe .= "echo \"\\n".self::ICONS." \".e107::getScBatch('viewforum', 'forum')->setVars(\$topic)->sc_icon(null).'|'.e107::getScBatch('view', 'forum')->setVars(\$topic)->sc_topic_icon().\"\\n\"; ";

		list($output, ) = $this->runInBootedCliDefining(array(
			'USERLV'              => 0,
			'IMAGE_new'           => 'PROBE-NEW',
			'IMAGE_nonew'         => 'PROBE-NO-NEW',
			'IMAGE_new_popular'   => 'PROBE-NEW-POPULAR',
			'IMAGE_nonew_popular' => 'PROBE-NO-NEW-POPULAR',
			'IMAGE_noreplies'     => 'PROBE-NO-REPLIES',
		), $probe);

		self::assertStringContainsString("\n".self::ICONS.' '.$icon.'|'.$icon."\n", "\n".implode("\n", $output)."\n");
	}

}
