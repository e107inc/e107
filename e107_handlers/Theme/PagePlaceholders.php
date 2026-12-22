<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 *
 */

namespace e107\Theme;

use e_parse;
use e_token_injector;

/**
 * Fills the {---CAPTION---} style placeholders of a finished page, encoding each value for the place its placeholder stands in.
 *
 * @internal
 */
final class PagePlaceholders
{
	const PLACEHOLDER = '\{---[A-Z_-]++\}';

	/** In raw text, where &lt; may not stand for a bracket, a value could make an end tag with the one before it. */
	const NOT_AFTER_BRACKET = '(?<!<)';

	const NAME_END = '(?=[\t\n\f\r />])';

	const RAW_TEXT_START = '(?:(?<r>textarea|style|xmp|noembed|noframes)|(?<ti>t[iI]tle)|(?<if>[iI]frame))' . self::NAME_END . e_token_injector::TAG_REST;

	const SCRIPT_START = 'scr[iI]pt' . self::NAME_END . e_token_injector::TAG_REST;

	const ATTRIBUTE = '~\G(?<before>(?:^</?[^\t\n\f\r />]++)?[\t\n\f\r /]*+)(?<name>' . e_token_injector::ATTRIBUTE_NAME . ')'
		. '(?:(?<equals>' . e_token_injector::ATTRIBUTE_EQUALS . ')(?<value>"[^"]*+"?+|\'[^\']*+\'?+|' . e_token_injector::ATTRIBUTE_UNQUOTED . ')?+)?+~';

	/** How many bytes the values may add to a page, so that a visitor's text naming placeholders over and over cannot grow it without limit. */
	const ROOM_IN_PAGE = 4194304;

	/** How many bytes the placeholders a value names may add to it. */
	const ROOM_IN_VALUE = 65536;

	/** @var e_parse */
	private $parser;

	/** @var array<string, string> */
	private $values = array();

	/** @var array<string, array<string, string>> the values already encoded, by encoding and placeholder */
	private $encoded = array();

	/** @var int how many bytes may still be added */
	private $room = 0;

	/**
	 * @param e_parse $parser
	 * @param array<string, string|null> $values by placeholder, braces and dashes included; a value may name the placeholders after it
	 */
	public function __construct(e_parse $parser, array $values)
	{
		$this->parser = $parser;

		foreach(array_reverse($values, true) as $placeholder => $value)
		{
			$this->values[$placeholder] = $this->fillWithin((string) $value, self::ROOM_IN_VALUE);
		}
	}

	/**
	 * @param string $page a whole response body
	 * @return string the page as given when it cannot be read
	 */
	public function fill($page)
	{
		return $this->fillWithin($page, self::ROOM_IN_PAGE);
	}

	/**
	 * @param string $markup
	 * @param int $room how many bytes the values may add
	 * @return string
	 */
	private function fillWithin($markup, $room)
	{
		$this->room = $room;

		return $this->fillMarkup($markup, false);
	}

	/**
	 * @param string $markup
	 * @param bool $isDrawing whether the markup is an inline SVG, where a slash closes any element
	 * @return string
	 */
	private function fillMarkup($markup, $isDrawing)
	{
		if(!$this->values || strpos($markup, '{---') === false)
		{
			return $markup;
		}

		$filled = preg_replace_callback(
			$this->markupPattern($isDrawing),
			function ($match)
			{
				if(!empty($match['placeholder']))
				{
					$filled = $this->replace($match['placeholder'], 'toMarkup');

					return ($match['bracket'] === '' || $filled === $match['placeholder']) ? $match['bracket'] . $filled : '&lt;' . $filled;
				}

				if(!empty($match['tag']))
				{
					return $this->fillTag($match['tag']);
				}

				if(!empty($match['drawing']))
				{
					return $this->fillMarkup($match['drawing'], true);
				}

				if(!empty($match['script']))
				{
					return $this->fillTag($match['script']) . $this->replace($match['code'], 'toScriptText', self::NOT_AFTER_BRACKET);
				}

				if(!empty($match['raw']))
				{
					$isStyle = (strcasecmp($match['r'], 'style') === 0);

					return $this->fillTag($match['raw']) . $this->replace($match['text'], $isStyle ? 'toStyleText' : 'toAttributeText', self::NOT_AFTER_BRACKET);
				}

				return $match[0];
			},
			$markup
		);

		return ($filled === null) ? $markup : $filled;
	}

	/**
	 * @param bool $isDrawing
	 * @return string
	 */
	private function markupPattern($isDrawing)
	{
		$drawing = '|(?<drawing><svg' . self::NAME_END . e_token_injector::TAG_REST . '(?<!/>)[^<]*+(?:<(?!/svg[\t\n\f\r />])[^<]*+)*+)';
		$open = $isDrawing ? '(?<!/>)' : '';

		return '~<' . e_token_injector::COMMENT
			. '|<(?:!|\?|/(?![a-zA-Z]))[^>]*+>?+'
			. ($isDrawing ? '' : $drawing)
			. '|(?<script><' . self::SCRIPT_START . $open . ')(?<code>' . e_token_injector::SCRIPT_TEXT . ')'
			. '|(?<raw><' . self::RAW_TEXT_START . $open . ')(?<text>' . e_token_injector::RAW_TEXT . ')'
			. '|(?<tag></?[a-zA-Z][^\t\n\f\r />]*+' . e_token_injector::TAG_REST . ')'
			. '|(?<bracket><?+)(?<placeholder>' . self::PLACEHOLDER . ')~i';
	}

	/**
	 * @param string $tag
	 * @return string
	 */
	private function fillTag($tag)
	{
		if(strpos($tag, '{---') === false)
		{
			return $tag;
		}

		$isImage = (preg_match('~^<[iI]mg' . self::NAME_END . '~i', $tag) === 1);

		return preg_replace_callback(
			self::ATTRIBUTE,
			function ($match) use ($isImage)
			{
				return isset($match['value']) ? $match['before'] . $match['name'] . $match['equals'] . $this->fillAttribute($match['name'], $match['value'], $isImage) : $match[0];
			},
			$tag
		);
	}

	/**
	 * @param string $name
	 * @param string $value as written, quotes included
	 * @param bool $isImage whether the attribute is an <img>'s, which runs no script from an image's own data
	 * @return string the value as written when filling it would name a script address
	 */
	private function fillAttribute($name, $value, $isImage)
	{
		$isAddress = $this->parser->isAddressAttribute($name);
		$runsScript = (stripos($name, 'on') === 0 || ($isAddress && $this->isScriptAddress($value, $isImage)));
		$filled = $this->replace($value, $runsScript ? 'toScriptText' : 'toAttributeText');

		if($value[0] !== '"' && $value[0] !== "'")
		{
			$filled = ($filled === '') ? '""' : strtr($filled, array("\t" => '&#9;', "\n" => '&#10;', "\f" => '&#12;', "\r" => '&#13;', ' ' => '&#32;'));
		}

		return ($isAddress && !$runsScript && $this->isScriptAddress($filled, $isImage)) ? $value : $filled;
	}

	/**
	 * @param string $value quotes included
	 * @param bool $isImage
	 * @return bool
	 */
	private function isScriptAddress($value, $isImage)
	{
		$address = trim($value, '"\'');

		return !($isImage && stripos($address, 'data:image/') === 0) && $this->parser->isScriptAddress($address);
	}

	/**
	 * @param string $text
	 * @param string $encoding the method that encodes a value for the text
	 * @param string $condition a pattern to hold where a placeholder starts
	 * @return string
	 */
	private function replace($text, $encoding, $condition = '')
	{
		return preg_replace_callback('~' . $condition . self::PLACEHOLDER . '~', function ($match) use ($encoding)
		{
			$placeholder = $match[0];

			if(!isset($this->values[$placeholder]))
			{
				return $placeholder;
			}

			if(!isset($this->encoded[$encoding][$placeholder]))
			{
				$this->encoded[$encoding][$placeholder] = $this->$encoding($this->values[$placeholder]);
			}

			$value = $this->encoded[$encoding][$placeholder];

			if(strlen($value) > $this->room)
			{
				return $placeholder;
			}

			$this->room -= strlen($value);

			return $value;
		}, $text);
	}

	/**
	 * @param string $value
	 * @return string
	 */
	private function toMarkup($value)
	{
		return $value;
	}

	/**
	 * @param string $value
	 * @return string
	 */
	private function toAttributeText($value)
	{
		return $this->parser->attributeValue($value);
	}

	/**
	 * @param string $value
	 * @return string the value as it stands inside a JavaScript or JSON string, whichever quotes it has
	 */
	private function toScriptText($value)
	{
		return strtr((string) substr($this->parser->toJsString($value), 1, -1), array('`' => '\u0060', '$' => '\u0024', '%' => '\u0025'));
	}

	/**
	 * @param string $value
	 * @return string the value as it stands inside a CSS string, whichever quotes it has
	 */
	private function toStyleText($value)
	{
		return preg_replace_callback('~[\x00-\x1F"\'()\\\\<>{};]~', function ($match)
		{
			return sprintf('\\%X ', ord($match[0]));
		}, $value);
	}
}
