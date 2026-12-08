<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

namespace Test;

/**
 * Asserts on the referrer policy of the pictures in rendered HTML; keep this trait in PHP 5.6 syntax.
 */
trait PictureReferrerPolicy
{
	/**
	 * @param string $html
	 * @param string $address part of the address of the pictures wanted, '' for every picture
	 * @return string the img tags of $html, in order, one to a line
	 */
	protected static function pictures($html, $address = '')
	{
		preg_match_all('~<img\b[^>]*>~', $html, $tags);

		return implode("\n", preg_grep('~'.preg_quote($address, '~').'~', $tags[0]));
	}

	/**
	 * Asserts that $html is $base with a no-referrer policy added to $count img tags, once each, and nothing else changed.
	 *
	 * @param int $count
	 * @param string $base the HTML as rendered before the policy was added
	 * @param string $html
	 * @return void
	 */
	protected static function assertOnlyTheReferrerPolicyWasAdded($count, $base, $html)
	{
		$policy = ' referrerpolicy=(["\'])no-referrer\1';

		self::assertStringNotContainsString('referrerpolicy', $base);
		self::assertSame($base, preg_replace('~'.$policy.'~', '', $html), 'more than the policy changed');
		self::assertSame(
			array($count, $count),
			array(preg_match_all('~'.$policy.'~', $html), preg_match_all('~<img\b[^>]*'.$policy.'[^>]*>~', $html)),
			'the policy is not on each picture once'
		);
	}
}
