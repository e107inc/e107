<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

/**
 * An inline edit whose token cannot verify is refused without a warning, whatever its field declares and its request posts.
 */
class adminUiInlineEditReadParmsTest extends \Codeception\Test\Unit
{
	/** @var array */
	private $savedPost;

	protected function _before()
	{
		require_once(e_HANDLER . 'admin_ui.php');
		require_once(__DIR__ . '/fixtures/AdminUiInlineEditProbeFixture.php');

		$this->savedPost = $_POST;
	}

	protected function _after()
	{
		$_POST = $this->savedPost;
	}

	/**
	 * @param array $post the request the inline editor would send
	 * @return string what the controller answered
	 */
	private function answerTo(array $post)
	{
		$controller = new AdminUiInlineEditProbeFixture();
		$_POST = $post;

		ob_start();

		try
		{
			$controller->InlineAjaxPage();
		}
		finally
		{
			$answer = ob_get_clean();
		}

		return $answer;
	}

	public function testAFieldDeclaredWithoutReadParmsIsRefusedWithoutAWarning()
	{
		$answer = $this->answerTo(array('name' => 'probe_title', 'value' => 'Renamed', 'pk' => 1, 'token' => 'not-a-hash'));

		$this->assertSame(defset('ADLAN_86', 'Forbidden'), $answer);
	}

	public function testARequestWithoutAValueOrTokenIsRefusedWithoutAWarning()
	{
		$answer = $this->answerTo(array('name' => 'probe_title'));

		$this->assertSame(defset('ADLAN_86', 'Forbidden'), $answer);
	}
}
