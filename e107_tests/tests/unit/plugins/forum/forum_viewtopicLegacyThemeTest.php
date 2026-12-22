<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

/**
 * @group plugins
 */
class forum_viewtopicLegacyThemeTest extends \Test\Unit
{
	use \Test\ForumRows;

	const THEME = 'tpstate1_legacy';

	protected function _before()
	{
		$this->haveForumTables();
		$this->copydir(codecept_data_dir(self::THEME), e_THEME.self::THEME);
	}

	protected function _after()
	{
		$this->dropForumRows();
	}

	/**
	 * A theme with neither a theme.xml nor a topic template has the page include the plugin's own template itself, ahead of the template loader.
	 */
	public function testATopicOffersTheQuickReplyFormUnderAThemeWithNoTemplateOfItsOwn()
	{
		$form = $this->quickReplyForms();

		self::assertSame(1, $form->length);
	}

	public function testATopicOffersTheThemesOwnQuickReplyBlock()
	{
		$block = '$FORUM_VIEWTOPIC_TEMPLATE[\'quickreply\'] = "';
		$template = str_replace($block, $block."<p id='theme-quickreply'></p>", file_get_contents(e_PLUGIN.'forum/templates/forum_viewtopic_template.php'), $placed);
		self::assertSame(1, $placed);
		$this->writeAppFile('e107_themes/'.self::THEME.'/templates/forum/forum_viewtopic_template.php', $template);

		$form = $this->quickReplyForms();

		self::assertSame(1, $form->length);
		self::assertStringContainsString('id="theme-quickreply"', $form->item(0)->ownerDocument->saveHTML($form->item(0)));
	}

	/**
	 * @return \DOMNodeList the reply forms on a topic page that the legacy theme drew for a member who may reply
	 */
	private function quickReplyForms()
	{
		$forumId = $this->haveForum('e107help legacy forum', $this->haveForum('e107help legacy category'));
		$threadId = $this->haveForumThread('e107help legacy thread', $forumId);
		$this->haveForumPost('e107help legacy post', $threadId, $forumId);

		$page = $this->renderInBootedCli('e107_plugins/forum/forum_viewtopic.php',
			"\$_GET = \$_REQUEST = array('id' => ".$threadId."); e107::getConfig()->setPref('plug_installed/forum', '2.0'); e107::includeLan(e_PLUGIN.'forum/languages/English/English_global.php'); ",
			self::BUFFERED, array('e_QUERY' => 'id='.$threadId, 'USERTHEME' => self::THEME));

		self::assertStringContainsString("<div id='".str_replace('_', '-', self::THEME)."'>", $page, 'precondition: the page has to be drawn by the legacy theme');

		return self::pageXPath($page)->query("//form[.//textarea[@name='post']]");
	}
}
