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
 * Public custom pages a WebDriver Cest plants with its own markup, and .e-ajax links on them that a probe answers.
 *
 * The Cest that uses it defines TIMEOUT, the seconds to wait for an answer.
 */
trait MarkupPages
{
	/**
	 * @return int the id of a public page with $text
	 */
	private function havePage(\WebDriverTester $I, $text)
	{
		return $I->haveInDatabase('e107_page', array(
			'page_title'     => 'Markup page',
			'page_text'      => '<p>A page.</p>'.$text,
			'page_class'     => '0',
			'page_author'    => 1,
			'page_datestamp' => time(),
		));
	}

	/**
	 * @param string $id the link's id; its answer writes "answered" into the span with id "$id-out" that follows it
	 * @param string $file where the probe serves the answer, relative to the site root
	 * @return string the link and its span
	 */
	private function eAjaxLinkThatAnswers(\WebDriverTester $I, $id, $file)
	{
		$I->haveProbe($file, json_encode(array(
			array('command' => 'invoke', 'target' => '#'.$id.'-out', 'method' => 'text', 'arguments' => array('answered')),
		)));

		return '<a id="'.$id.'" class="e-ajax" data-ajax-type="GET" href="/'.$file.'#'.$id.'-out">ask</a> <span id="'.$id.'-out"></span>';
	}

	/**
	 * Waits until the link {@see MarkupPages::eAjaxLinkThatAnswers()} made with $id has had its answer.
	 */
	private function waitForTheAnswer(\WebDriverTester $I, $id)
	{
		$I->waitForJS('return document.getElementById('.json_encode($id.'-out').').textContent === "answered";', self::TIMEOUT);
	}
}
