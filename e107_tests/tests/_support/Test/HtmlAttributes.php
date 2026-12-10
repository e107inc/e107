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
 * Reads the attributes of a fragment of HTML the way a browser would build its elements; for a test that uses {@see PageXPath}.
 */
trait HtmlAttributes
{
	/**
	 * @param string $html
	 * @return array the names of the event handler attributes in $html
	 */
	protected function handlerAttributes($html)
	{
		return $this->attributesOf($html, '//@*[starts-with(translate(name(), "ON", "on"), "on")]', true);
	}

	/**
	 * @param string $html
	 * @param string $query an XPath query for attributes
	 * @param bool   $names true for the attributes' names rather than their values
	 * @return array
	 */
	protected function attributesOf($html, $query, $names = false)
	{
		$found = array();

		foreach (self::pageXPath('<div>'.$html.'</div>')->query($query) as $attribute)
		{
			$found[] = $names ? $attribute->nodeName : $attribute->nodeValue;
		}

		return $found;
	}

	/**
	 * Fails the test if $html, read as the body of a page, holds an svg element, an event handler or autofocus attribute, or a javascript: address.
	 *
	 * @param string $html
	 * @param string $label names the case in a failure
	 * @return void
	 */
	protected function assertNoMarkupIn($html, $label)
	{
		foreach (self::bodyXPath($html)->query('//*') as $element)
		{
			$this->assertNotSame('svg', $element->nodeName, $label.': '.$html);

			foreach ($element->attributes as $attribute)
			{
				$this->assertStringStartsNotWith('on', $attribute->name, $label.': '.$html);
				$this->assertNotSame('autofocus', $attribute->name, $label.': '.$html);

				$value = html_entity_decode($attribute->value, ENT_QUOTES | ENT_HTML5, 'UTF-8');
				$this->assertStringStartsNotWith('javascript:', strtolower(preg_replace('/[\x00-\x20]/', '', $value)), $label.': '.$html);
			}
		}
	}
}
