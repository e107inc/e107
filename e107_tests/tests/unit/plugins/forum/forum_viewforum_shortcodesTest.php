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
class forum_viewforum_shortcodesTest extends \Codeception\Test\Unit
{
	/** @var plugin_forum_viewforum_shortcodes */
	private $sc;

	protected function _before()
	{
		e107::lan('forum', 'front', true);

		require_once(e_PLUGIN . 'forum/forum_class.php');
		require_once(e_PLUGIN . 'forum/shortcodes/batch/viewforum_shortcodes.php');

		$this->sc = $this->make('plugin_forum_viewforum_shortcodes');
	}

	public function testTheNewTopicButtonIsNotPrintedForAVisitorWhoMayNotStartATopic()
	{
		$this->sc->setVars(array('forum_name' => 'General'));

		self::assertSame('', $this->sc->sc_newthreadbutton());
	}

	public function testTheNewTopicButtonLinksToThePostingPageForAVisitorWhoMay()
	{
		$this->sc->setVars(array('ntUrl' => '/forum/post/?f=nt&amp;id=2'));

		self::assertSame("<a href='/forum/post/?f=nt&amp;id=2'>" . IMAGE_newthread . '</a>', $this->sc->sc_newthreadbutton());
	}
}
