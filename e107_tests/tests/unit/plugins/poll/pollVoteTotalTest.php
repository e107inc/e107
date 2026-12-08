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
 *
 * The vote total and percentages a stored poll prints with its results.
 */
class pollVoteTotalTest extends \Codeception\Test\Unit
{
	use \Test\PollRows;

	protected function _before()
	{
		require_once(e_PLUGIN.'poll/poll_class.php');
	}

	/**
	 * Every write of a poll's votes ends them in a separator.
	 *
	 * @see https://github.com/e107inc/e107/issues/6767
	 */
	public function testAStoredPollSumsItsVotesWithoutAWarning()
	{
		$text = $this->renderWithoutWarnings("Yes\x01No\x01", "3\x011\x01");

		$this->assertStringContainsString('75%', $text);
		$this->assertStringContainsString('25%', $text);
	}

	/**
	 * An edit that adds one option leaves the new option's count empty until its first vote.
	 *
	 * @see https://github.com/e107inc/e107/issues/6767
	 */
	public function testAPollEditedToAddAnOptionSumsItsVotesWithoutAWarning()
	{
		$text = $this->renderWithoutWarnings("Yes\x01No\x01Maybe\x01", "3\x011\x01");

		$this->assertStringContainsString('75%', $text);
		$this->assertStringContainsString('25%', $text);
		$this->assertStringContainsString(POLLAN_31.': 0', $text, 'The added option shows a count of nothing as 0.');
	}

	/**
	 * An edit that removes an option leaves its count stored until the poll's next vote drops it.
	 */
	public function testAPollTotalsOnlyTheOptionsItStillHas()
	{
		$text = $this->renderWithoutWarnings("Yes\x01No\x01", "3\x011\x014\x01");

		$this->assertStringContainsString('75%', $text);
		$this->assertStringContainsString('25%', $text);
	}

	/**
	 * Renders a stored poll's results, failing on any warning raised on the way.
	 *
	 * @return string
	 */
	private function renderWithoutWarnings($options, $votes)
	{
		$warnings = array();

		set_error_handler(function ($severity, $message) use (&$warnings)
		{
			if(!(error_reporting() & $severity))
			{
				return false;
			}

			$warnings[] = $message;

			return true;
		}, E_WARNING);

		try
		{
			$text = (new poll())->render_poll($this->pollRow(array(
				'poll_id'      => 9408,
				'poll_options' => $options,
				'poll_votes'   => $votes,
				'poll_comment' => 0,
			)), 'menu', 'oldpolls', true);
		}
		finally
		{
			restore_error_handler();
		}

		$this->assertSame(array(), $warnings);

		return $text;
	}
}
