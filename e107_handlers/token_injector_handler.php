<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 *
 * Automatic CSRF token injection into the finished page.
 */

if(!defined('e107_INIT'))
{
	exit;
}

/**
 * Adds the CSRF token to every eligible form in the finished page.
 *
 * e_form::open() has never emitted a token and a large part of core, plus an
 * unbounded set of third-party plugins, writes raw <form> markup, so token
 * protection has always been opt-in and mostly opted out of. Injecting at the
 * output-buffer flush chokepoint, {@see e_http_header::setContent()}, makes it
 * opt-out instead and requires no plugin changes.
 *
 * Eligibility is deliberately narrow, because a token sent to the wrong place is
 * worse than no token at all:
 *
 * - the response has to be HTML, since the same buffer also carries XML feeds and
 *   sitemaps;
 * - the form has to be method="post", because a GET form would carry the token
 *   into the query string, the Referer header and the access log;
 * - the action has to resolve to this host, because a form posting to a payment
 *   gateway or an external search would otherwise hand the session's CSRF token
 *   to a third party. Anything that cannot be proven same-origin is left alone;
 * - no other form may be open, because a browser ignores a <form> start tag
 *   until the open form's </form> and the token would join the open form. A
 *   form inside <template> is exempt, and opens or closes nothing;
 * - markup inside <textarea>, <script> and HTML comments is never touched. The
 *   language-file editor and several plugin admin areas legitimately place form
 *   markup inside a textarea, and writing into one corrupts the content on save.
 *
 * The token is inserted immediately after the form's opening tag rather than
 * before its closing tag. That position is always inside the form element even
 * when the markup is a legacy <form><table> construction, where an input placed
 * last would be foster-parented out of the table by the browser and never
 * submitted. A form that already carries e_form::token() ends up with two
 * identical hidden inputs, which PHP resolves last-wins to the same value.
 *
 * Two deliberate changes to rendered HTML follow from this, on the front end as
 * well as in the admin area: every same-origin POST form gains a hidden input as
 * its FIRST child, which shifts what a theme's form > :first-child rule selects,
 * and every HTML page gains a <meta name="e-token"> before </head>. Neither is
 * configurable: {@see e_form::token()} is deprecated and core no longer emits a
 * token by hand anywhere, so injection is the only thing standing between a form
 * and the refusal in {@see e_core_session::check()}.
 */
class e_token_injector
{
	const FIELD_NAME = 'e-token';

	/**
	 * Matches an attribute name, whose first character may be an equals sign.
	 *
	 * @internal
	 */
	const ATTRIBUTE_NAME = '[^\t\n\f\r />][^\t\n\f\r />=]*+';

	/**
	 * Matches the equals sign between an attribute's name and its value, with the whitespace around it.
	 *
	 * @internal
	 */
	const ATTRIBUTE_EQUALS = '[\t\n\f\r ]*+=[\t\n\f\r ]*+';

	/**
	 * Matches an unquoted attribute value.
	 *
	 * @internal
	 */
	const ATTRIBUTE_UNQUOTED = '[^\t\n\f\r >"\'][^\t\n\f\r >]*+';

	/**
	 * Matches whatever follows an attribute's name as a browser reads it, with the value, quotes removed, as its one group.
	 *
	 * @internal
	 */
	const ATTRIBUTE_VALUE = '(?:' . self::ATTRIBUTE_EQUALS . '(?|"([^"]*+)"?+|\'([^\']*+)\'?+|(' . self::ATTRIBUTE_UNQUOTED . '))?)?';

	/**
	 * Matches the attributes of a tag up to its closing >, capturing nothing.
	 *
	 * @internal
	 */
	const ATTRIBUTES = '(?:[\t\n\f\r /]*+' . self::ATTRIBUTE_NAME . '(?:' . self::ATTRIBUTE_EQUALS
		. '(?:"[^"]*+"?+|\'[^\']*+\'?+|' . self::ATTRIBUTE_UNQUOTED . ')?)?)*+[\t\n\f\r /]*+';

	/**
	 * Matches the rest of a tag after its name: its attributes and the closing > a page may leave out.
	 *
	 * @internal
	 */
	const TAG_REST = self::ATTRIBUTES . '>?+';

	/**
	 * Matches a comment after its <, up to the end of the page when nothing closes it.
	 *
	 * @internal
	 */
	const COMMENT = '!--(?:-?>|(?:[^-]++|-(?!->|-!>))*+(?:--!?>|\z))';

	/**
	 * Matches the text of an element whose content a browser does not read as markup, the name read into the group <r>, <ti> for title or <if> for iframe, and none for noscript.
	 *
	 * @internal
	 */
	const RAW_TEXT = '[^<]*+(?:<(?!/(?(<r>)\k<r>|(?(<ti>)t[iI]tle|(?(<if>)[iI]frame|noscr[iI]pt)))[\t\n\f\r />])[^<]*+)*+';

	/**
	 * Matches the text of a script element.
	 *
	 * @internal
	 */
	const SCRIPT_TEXT = '[^<]*+(?:(?:<!--(?:-*+>|[^<-]*+(?:(?:-(?!->)'
		. '|<scr[iI]pt(?=[\t\n\f\r />])[^<-]*+(?:(?:-(?!->)|<(?!/scr[iI]pt[\t\n\f\r />]))[^<-]*+)*+(?:</scr[iI]pt(?=[\t\n\f\r />])|(?=-->)|\z)'
		. '|<(?!/?scr[iI]pt[\t\n\f\r />]))[^<-]*+)*+(?:-->|(?=</scr[iI]pt[\t\n\f\r />])|\z))'
		. '|<(?!/scr[iI]pt[\t\n\f\r />]))[^<]*+)*+';

	/**
	 * Matches <form> and <template> start and end tags, with the name and any slash as its first group.
	 * Everything else is read as a browser with scripting on reads it, and skipped.
	 * Not modelled: foreign content (svg, math), where a token can land in what a browser reads as an attribute.
	 *
	 * @internal
	 */
	const PATTERN = '~<(?:(?!/?+[a-eg-hj-moq-ru-wyzA-EG-HJ-MOQ-RU-WYZ]|/[iInNpPsSxX]|[iI](?![fF])|[sS](?![cCtT])|/[tT](?![eE])|[tT](?![eEiI])|[pP](?![lL])|/?+[fF](?![oO])|[nN](?![oO])|[xX](?![mM]))'
		. '(?:(/?(?:form|template))(?=[\t\n\f\r />])' . self::ATTRIBUTES . '>'
		. '|(?:' . self::COMMENT
		. '|(?:!|\?|/(?![a-zA-Z]))[^>]*+>?+'
		. '|pla[iI]ntext(?=[\t\n\f\r />]).*+'
		. '|(?:(?<r>textarea|style|xmp|noembed|noframes)|(?<ti>t[iI]tle)|(?<if>[iI]frame)|noscr[iI]pt)(?=[\t\n\f\r />])' . self::TAG_REST
		. self::RAW_TEXT . '(?:</[^\t\n\f\r />]*+' . self::TAG_REST . '|\z)'
		. '|scr[iI]pt(?=[\t\n\f\r />])' . self::TAG_REST . self::SCRIPT_TEXT . '(?:</scr[iI]pt' . self::TAG_REST . '|\z))(*SKIP)(*F))'
		. '|/?[a-zA-Z](?:[^>=]*+>|[^\t\n\f\r />]*+' . self::TAG_REST . ')(*SKIP)(*F))~is';

	/**
	 * Reads up to four attributes of a start tag from the offset, stopping once a method and an action are read, with the first method's name and value as the first two groups, the first action's as the next two, and the sixth set when another attribute follows.
	 */
	private static $methodAndAction = '~\G(?:^<[^\t\n\f\r />]*+)?(?:[\t\n\f\r /]*+(?:'
		. '(?(1)(?!)|([mM][eE][tT][hH][oO][dD])(?![^\t\n\f\r />=])' . self::ATTRIBUTE_VALUE . '(?(3)(*ACCEPT)))'
		. '|(?(3)(?!)|([aA][cC][tT][iI][oO][nN])(?![^\t\n\f\r />=])' . self::ATTRIBUTE_VALUE . '(?(1)(*ACCEPT)))'
		. '|' . self::ATTRIBUTE_NAME . self::ATTRIBUTE_VALUE . ')){0,4}+(?:(?=[\t\n\f\r /]*+' . self::ATTRIBUTE_NAME . ')()|)~';

	/**
	 * Gate and transform a finished page.
	 *
	 * @param string $content whole response body
	 * @return string
	 */
	public static function process($content)
	{
		if(!is_string($content) || $content === '')
		{
			return $content;
		}

		// In a mode that does not ask a write for a token, publishing one here is
		// not merely wasted work. It would stamp a live session token into every
		// same-origin form on the page, including one an author or an attacker put
		// in a news item, and this pass cannot tell whose form is whose.
		//
		// e_TOKEN itself is still minted, because a fair amount of core writes it
		// into a form by hand and some of those read the bare constant.
		if(!e_session::modeUsesToken())
		{
			return $content;
		}

		$token = defset('e_TOKEN');

		if(empty($token) || !self::isHtmlResponse())
		{
			return $content;
		}

		return self::inject($content, $token, self::currentHosts());
	}

	/**
	 * Inject the token into every eligible form, and into the document head.
	 *
	 * Kept free of globals so it can be exercised directly.
	 *
	 * @param string $content whole response body
	 * @param string $token   value of e_TOKEN
	 * @param array  $hosts   normalised hosts that count as this origin
	 * @return string
	 */
	public static function inject($content, $token, array $hosts)
	{
		$token = htmlspecialchars($token, ENT_QUOTES);

		$content = self::injectMeta($content, $token);

		if(stripos($content, '<form') === false)
		{
			return $content;
		}

		$field = '<input type="hidden" name="' . self::FIELD_NAME . '" value="' . $token . '" />';

		$formIsOpen = false;
		$templateDepth = 0;
		$lastTag = null;
		$lastReplacement = '';

		$replaced = preg_replace_callback(
			self::PATTERN,
			function ($match) use ($field, $hosts, &$formIsOpen, &$templateDepth, &$lastTag, &$lastReplacement)
			{
				$closing = ($match[1][0] === '/');

				if(strcasecmp($match[1], $closing ? '/template' : 'template') === 0)
				{
					$templateDepth = $closing ? max(0, $templateDepth - 1) : $templateDepth + 1;

					return $match[0];
				}

				if($closing)
				{
					if($templateDepth === 0)
					{
						$formIsOpen = false;
					}

					return $match[0];
				}

				if($templateDepth === 0)
				{
					if($formIsOpen)
					{
						return $match[0];
					}

					$formIsOpen = true;
				}

				if($match[0] !== $lastTag)
				{
					$lastTag = $match[0];
					$lastReplacement = e_token_injector::isEligibleForm($match[0], $hosts) ? $match[0] . $field : $match[0];
				}

				return $lastReplacement;
			},
			$content
		);

		return ($replaced === null) ? $content : $replaced;
	}

	/**
	 * Does this opening form tag describe a same-origin POST?
	 *
	 * @param string $tag opening <form ...> tag, as written
	 * @param array  $hosts normalised hosts that count as this origin
	 * @return bool
	 */
	public static function isEligibleForm($tag, array $hosts)
	{
		$attributes = self::readAttributes($tag);

		if(!isset($attributes['method']) || strcasecmp($attributes['method'], 'post') !== 0)
		{
			return false;
		}

		if(!isset($attributes['action']))
		{
			return true;
		}

		$action = str_replace(array("\t", "\n", "\r"), '', $attributes['action']);
		$action = trim($action, "\x00..\x20");

		return self::isSameOrigin($action, $hosts);
	}

	/**
	 * Read the method and action of a start tag, keeping the first of each name as a browser does.
	 *
	 * @param string $tag start tag, as written
	 * @return array<string, string> decoded values by name, for the names the tag carries
	 */
	private static function readAttributes($tag)
	{
		$attributes = array();
		$offset = 0;
		$more = true;

		while($more && count($attributes) < 2 && preg_match(self::$methodAndAction, $tag, $match, 0, $offset))
		{
			$offset += strlen($match[0]);
			$more = isset($match[6]);

			foreach(array('method' => 1, 'action' => 3) as $name => $group)
			{
				if(!isset($attributes[$name]) && !empty($match[$group]))
				{
					$attributes[$name] = isset($match[$group + 1]) ? html_entity_decode($match[$group + 1], ENT_QUOTES, 'UTF-8') : '';
				}
			}
		}

		return $attributes;
	}

	/**
	 * Would a browser send this form action back to one of our own hosts?
	 *
	 * Fails closed: anything that cannot be resolved with certainty is refused.
	 * An ampersand before the query or fragment is refused.
	 *
	 * @param string $action decoded form action
	 * @param array  $hosts  normalised hosts that count as this origin
	 * @return bool
	 */
	public static function isSameOrigin($action, array $hosts)
	{
		if($action === '' || $action[0] === '#' || $action[0] === '?')
		{
			return true;
		}

		if(strpos((string) substr($action, 0, strcspn($action, '?#')), '&') !== false)
		{
			return false;
		}

		// A backslash is normalised to a slash by browsers, so "\\evil.com" and
		// "/\evil.com" are both off-origin. No legitimate action contains one.
		if(strpos($action, '\\') !== false)
		{
			return false;
		}

		if(strncmp($action, '//', 2) === 0)
		{
			return self::hostMatches((string) substr($action, 2), $hosts);
		}

		if($action[0] === '/')
		{
			return true;
		}

		if(preg_match('~^https?://~i', $action, $match))
		{
			return self::hostMatches((string) substr($action, strlen($match[0])), $hosts);
		}

		if(preg_match('~^[a-z][a-z0-9+.\-]*:~', eShims::strtolower($action)))
		{
			return false;
		}

		return true;
	}

	/**
	 * @param string $rest everything after the scheme and its slashes
	 * @param array  $hosts normalised hosts that count as this origin
	 * @return bool
	 */
	private static function hostMatches($rest, array $hosts)
	{
		$authority = (string) substr($rest, 0, strcspn($rest, '/?#'));

		$at = strrpos($authority, '@');

		if($at !== false)
		{
			$authority = (string) substr($authority, $at + 1);
		}

		if($authority === '')
		{
			return false;
		}

		return in_array(self::normaliseHost($authority), $hosts, true);
	}

	/**
	 * Hosts a form may post to without leaving this site.
	 *
	 * @return array
	 */
	public static function currentHosts()
	{
		$hosts = array();

		if(!empty($_SERVER['HTTP_HOST']))
		{
			$hosts[] = self::normaliseHost($_SERVER['HTTP_HOST']);
		}

		$siteurl = defset('SITEURL');

		if(!empty($siteurl))
		{
			$parts = parse_url($siteurl);

			if(!empty($parts['host']))
			{
				$hosts[] = self::normaliseHost($parts['host'] . (empty($parts['port']) ? '' : ':' . $parts['port']));
			}
		}

		return array_values(array_unique(array_filter($hosts)));
	}

	/**
	 * @param string $host
	 * @return string
	 */
	private static function normaliseHost($host)
	{
		$host = strtolower(trim($host));
		$host = rtrim($host, '.');

		return preg_replace('~:(80|443)$~', '', $host);
	}

	/**
	 * Publish the token in the document head so scripts can find it on a page
	 * that has no form of its own.
	 *
	 * @param string $content
	 * @param string $token already escaped for an attribute value
	 * @return string
	 */
	private static function injectMeta($content, $token)
	{
		$position = stripos($content, '</head>');

		if($position === false)
		{
			return $content;
		}

		return substr_replace($content, '<meta name="' . self::FIELD_NAME . '" content="' . $token . '" />' . "\n", $position, 0);
	}

	/**
	 * Is the response we are about to send HTML?
	 *
	 * Nothing in e107 routes Content-Type through e_http_header, so the pending
	 * header list is consulted directly. It is reliable here because the whole
	 * response is still buffered.
	 *
	 * @return bool
	 */
	private static function isHtmlResponse()
	{
		$type = null;

		foreach(headers_list() as $header)
		{
			if(strncasecmp($header, 'Content-Type:', 13) === 0)
			{
				$type = (string) substr($header, 13);
			}
		}

		if($type === null)
		{
			// PHP does not list the implicit default, so ask for it.
			$type = (string) ini_get('default_mimetype');
		}

		$semicolon = strpos($type, ';');

		if($semicolon !== false)
		{
			$type = (string) substr($type, 0, $semicolon);
		}

		$type = strtolower(trim($type));

		return ($type === '' || $type === 'text/html' || $type === 'application/xhtml+xml');
	}
}
