<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 *
 */

namespace e107\User;

use e107\Passkey\Ceremony;
use e107\Passkey\Passkey;
use e107\Theme\Page;
use InvalidArgumentException;

/**
 * The HTML of the passkey pages, drawn from the passkey template; whatever a member typed is escaped here, and never parsed.
 *
 * @internal {@see PasskeySettings} and {@see PasskeySignIn} draw their pages through it, and the sign-in link finds the Site URL's sign-in page with {@see PasskeyPages::addressAtSiteUrl()}.
 */
final class PasskeyPages
{
	/** @var string[] the texts these pages and {@see PasskeySettings} read */
	private static $textKeys = array('never', 'made_for', 'other_address', 'added', 'renamed', 'removed', 'wrong_password', 'name_refused', 'too_slow', 'full', 'not_added', 'not_renamed', 'not_removed', 'not_found', 'form_expired', 'last_kept', 'now_asks', 'no_longer_asks', 'add_one_first', 'not_switched');

	/** @var array */
	private $template;

	/** @var string */
	private $pageUrl;

	/** @var string */
	private $siteUrl;

	/** @var string */
	private $formToken;

	/** @var callable */
	private $parse;

	/** @var callable */
	private $formatDate;

	/** @var callable */
	private $loadScript;

	/**
	 * @param array $template passkey_template.php's $PASSKEY_TEMPLATE: 'list', 'create', 'rename', 'remove' and 'signin', each with a 'caption', and 'texts', where [x] stands for a passkey's name or an address
	 * @param string $pageUrl the address of the page, with its query word
	 * @param string $siteUrl the Site URL preference, drawn as is in the note for a member at another address, which the service gives only for a Site URL passkeys work at
	 * @param string $formToken the session's e-token
	 * @param callable $parse given template markup and an array of variables, returns HTML
	 * @param callable $formatDate given a unix time, returns it as the member reads dates
	 * @param callable $loadScript puts the passkey script on the page being drawn
	 */
	public function __construct(array $template, $pageUrl, $siteUrl, $formToken, callable $parse, callable $formatDate, callable $loadScript)
	{
		if(!is_string($pageUrl) || '' === $pageUrl || !is_string($siteUrl) || !is_string($formToken))
		{
			throw new InvalidArgumentException('A page address is a non-empty string, and the Site URL and a form token are strings.');
		}

		$missing = array_diff(self::$textKeys, array_keys(isset($template['texts']) && is_array($template['texts']) ? $template['texts'] : array()));

		if(array() !== $missing)
		{
			throw new InvalidArgumentException('The template has no text for '.implode(', ', $missing).'.');
		}

		$this->template = $template;
		$this->pageUrl = $pageUrl;
		$this->siteUrl = $siteUrl;
		$this->formToken = $formToken;
		$this->parse = $parse;
		$this->formatDate = $formatDate;
		$this->loadScript = $loadScript;
	}

	/**
	 * @param array<string, int> $parameters added to the query string after the query word
	 * @return string the address, not yet escaped for HTML
	 */
	public function address(array $parameters = array())
	{
		$url = $this->pageUrl;

		foreach($parameters as $name => $value)
		{
			$url .= '&'.rawurlencode($name).'='.rawurlencode((string) $value);
		}

		return $url;
	}

	/**
	 * @param string $key one of the message texts
	 * @param string $name the passkey's name, for a text that has [x]
	 * @return string HTML
	 */
	public function message($key, $name = '')
	{
		return str_replace('[x]', $this->name($name), $this->text($key));
	}

	/**
	 * @param Passkey[] $passkeys
	 * @param int[] $notForThisSite the ids of those made for another address
	 * @param bool $available whether passkeys can be added and renamed here
	 * @param bool $atAnotherAddress whether the service says passkeys work at the Site URL and only this request's address is in the way, which links the note to the Site URL
	 * @param bool $full whether the account holds as many as it may
	 * @param bool|null $alwaysAsks true draws the form to stop always asking for a passkey; false the form to start, with its warning; null neither
	 * @param int|null $kept the id of the passkey drawn with why it cannot be removed in place of its Remove link
	 * @return Page
	 */
	public function listing(array $passkeys, array $notForThisSite, $available, $atAnotherAddress, $full, $alwaysAsks, $kept)
	{
		return $this->page('list', function () use ($passkeys, $notForThisSite, $available, $atAnotherAddress, $full, $alwaysAsks, $kept)
		{
			$part = $this->template['list'];
			$html = $this->parse($part[true === $alwaysAsks ? 'start_always_asks' : 'start']);

			if($atAnotherAddress)
			{
				$html .= $this->otherAddressNote($passkeys);
			}
			elseif(!$available)
			{
				$html .= $this->parse($part['unavailable']);
			}

			$html .= array() === $passkeys ? $this->parse($part['none']) : $this->table($passkeys, $notForThisSite, $available, $kept);

			if($available)
			{
				$html .= $full ? $this->parse($part['full']) : $this->addForm($passkeys);
			}

			if(null !== $alwaysAsks)
			{
				$html .= $alwaysAsks ? $this->form('passkey-stop-asking', 'stop_asking', array(), $part['stop_asking']) : $this->form('passkey-always-ask', 'always_ask', array(), $part['always_ask']);
			}

			return $html;
		});
	}

	/**
	 * The page sends the browser's answer back, and never offers the prompt again once it has; drawing it puts the passkey script on the page.
	 *
	 * @param Ceremony $ceremony
	 * @return Page
	 */
	public function creation(Ceremony $ceremony)
	{
		return $this->page('create', function () use ($ceremony)
		{
			return $this->ceremonyForm('passkey-create', 'create', 'create', $ceremony, array('PASSKEY_CANCEL_URL' => $this->escape($this->address())), '');
		});
	}

	/**
	 * The page asks the browser for a passkey of this site and sends its answer back; drawing it puts the passkey script on the page.
	 *
	 * It is drawn without the theme's layout, between the sign-in view's header and footer, and draws the messages queued for the request itself.
	 *
	 * @param Ceremony $ceremony from {@see \e107\Passkey\Passkeys::beginSignIn()}
	 * @param string $loginUrl the sign-in page with a password, which the page links back to
	 * @param bool $atOnce whether the browser is asked as the page loads; otherwise only once the visitor presses the button
	 * @param callable $renderMessages returns the HTML of the messages queued for this request
	 * @return Page
	 */
	public function signingIn(Ceremony $ceremony, $loginUrl, $atOnce, $renderMessages)
	{
		if(!is_bool($atOnce) || !is_callable($renderMessages))
		{
			throw new InvalidArgumentException('Whether to ask at once is a boolean, and what draws the messages callable.');
		}

		$page = $this->page('signin', function () use ($ceremony, $loginUrl, $atOnce, $renderMessages)
		{
			return $this->ceremonyForm('passkey-signin', 'signin', 'get', $ceremony, array(
				'PASSKEY_LOGIN_URL' => $this->escape($loginUrl),
				'PASSKEY_MESSAGES'  => (string) call_user_func($renderMessages),
			), $atOnce ? '' : " data-passkey-wait=''");
		}, 'login_page');

		return $page->withoutLayout((string) $this->template['signin']['header'], (string) $this->template['signin']['footer']);
	}

	/**
	 * Call it to point a request at another address to a passkey page at the Site URL.
	 *
	 * @param string $siteUrl the Site URL preference
	 * @param string $relativeUrl the page's address under the site's root, as a page's RELATIVE_URL gives it
	 * @return string the page at the Site URL, not yet escaped for HTML
	 */
	public static function addressAtSiteUrl($siteUrl, $relativeUrl)
	{
		if(!is_string($siteUrl) || !is_string($relativeUrl))
		{
			throw new InvalidArgumentException('A Site URL and a relative address are strings.');
		}

		return rtrim($siteUrl, '/').'/'.$relativeUrl;
	}

	/**
	 * @param Passkey $passkey
	 * @return Page
	 */
	public function renaming(Passkey $passkey)
	{
		return $this->page('rename', function () use ($passkey)
		{
			return $this->form('passkey-rename', 'rename', array('passkey_id' => $passkey->getId()), $this->template['rename']['body'], array(
				'PASSKEY_NAME_VALUE' => $this->escape($passkey->getName()),
			));
		});
	}

	/**
	 * @param Passkey $passkey
	 * @return Page
	 */
	public function removal(Passkey $passkey)
	{
		return $this->page('remove', function () use ($passkey)
		{
			return $this->form('passkey-remove', 'remove', array('passkey_id' => $passkey->getId()), $this->template['remove']['body'], array(
				'PASSKEY_NAME' => $this->name($passkey->getName()),
			));
		});
	}

	/**
	 * @param Passkey[] $passkeys
	 * @param int[] $notForThisSite
	 * @param bool $renamable
	 * @param int|null $kept
	 * @return string
	 */
	private function table(array $passkeys, array $notForThisSite, $renamable, $kept)
	{
		$part = $this->template['list'];
		$rows = '';

		foreach($passkeys as $passkey)
		{
			$id = $passkey->getId();
			$lastUsed = $passkey->getLastUsed();

			$rows .= $this->parse($part['row'], array(
				'PASSKEY_NAME'       => $this->name($passkey->getName()),
				'PASSKEY_ADDED'      => $this->escape(call_user_func($this->formatDate, $passkey->getCreated())),
				'PASSKEY_LAST_USED'  => $this->escape(0 === $lastUsed ? $this->text('never') : call_user_func($this->formatDate, $lastUsed)),
				'PASSKEY_ELSEWHERE'  => in_array($id, $notForThisSite, true) ? $this->parse($part['elsewhere'], array(
					'PASSKEY_ADDRESS_NOTE' => str_replace('[x]', $this->escape($passkey->getRelyingPartyId()), $this->text('made_for')),
				)) : '',
				'PASSKEY_RENAME'     => $renamable ? $this->parse($part['rename'], array('PASSKEY_URL' => $this->escape($this->address(array('rename' => $id))))) : '',
				'PASSKEY_REMOVE'     => $id === $kept ? $this->parse($part['kept'], array('PASSKEY_KEPT_NOTE' => $this->text('last_kept'))) : $this->parse($part['remove'], array('PASSKEY_URL' => $this->escape($this->address(array('remove' => $id))))),
			));
		}

		return $this->parse($part['table_start']).$rows.$this->parse($part['table_end']);
	}

	/**
	 * @param Passkey[] $passkeys
	 * @return string the note that passkeys work at the Site URL, with a link to this page there
	 */
	private function otherAddressNote(array $passkeys)
	{
		$link = "<a href='".$this->escape(self::addressAtSiteUrl($this->siteUrl, PasskeySettings::RELATIVE_URL))."'>".$this->escape($this->siteUrl).'</a>';

		return $this->parse($this->template['list'][array() === $passkeys ? 'other_address_none' : 'other_address'], array(
			'PASSKEY_OTHER_ADDRESS' => str_replace('[x]', $link, $this->text('other_address')),
		));
	}

	/**
	 * The script shows one of the two hidden notes in place of the form where this page is not a secure context or the browser has no WebAuthn.
	 *
	 * @param Passkey[] $passkeys
	 * @return string
	 */
	private function addForm(array $passkeys)
	{
		call_user_func($this->loadScript);

		return "<div data-passkey-offer=''>"
			."<div data-passkey-insecure='' hidden='hidden'>".$this->otherAddressNote($passkeys).'</div>'
			."<div data-passkey-unsupported='' hidden='hidden'>".$this->parse($this->template['list']['unsupported']).'</div>'
			."<div data-passkey-add=''>".$this->form('passkey-add', 'add', array(), $this->template['list']['add']).'</div>'
			.'</div>';
	}

	/**
	 * @param string $id the form's id
	 * @param string $action what {@see PasskeySettings} is asked to do
	 * @param array<string, int> $fields hidden fields beside the action and the token
	 * @param string $markup the template's form body
	 * @param array<string, string> $vars HTML for the body's variables
	 * @return string
	 */
	private function form($id, $action, array $fields, $markup, array $vars = array())
	{
		$hidden = '';

		foreach($fields as $name => $value)
		{
			$hidden .= $this->hidden($name, (string) $value);
		}

		return $this->formTag($id, $action, '').$hidden.$this->parse($markup, $vars + array('PASSKEY_CANCEL_URL' => $this->escape($this->address()))).'</form>';
	}

	/**
	 * @param string $id the form's id
	 * @param string $action what the page is asked to do, which names the template's part too
	 * @param string $kind 'create' or 'get', as passkey.js asks the browser
	 * @param Ceremony $ceremony
	 * @param array<string, string> $vars HTML for the body's variables
	 * @param string $attributes more for the form tag, already escaped, each with a leading space
	 * @return string the form that runs the ceremony; drawing it puts the passkey script on the page
	 */
	private function ceremonyForm($id, $action, $kind, Ceremony $ceremony, array $vars, $attributes)
	{
		call_user_func($this->loadScript);

		$options = json_encode($ceremony->getOptions(), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
		$hidden = $this->hidden('passkey_ticket', $ceremony->getTicket())."<input type='hidden' name='passkey_answer' value='' data-passkey-answer='' />";

		return $this->formTag($id, $action, " data-passkey-ceremony='".$kind."' data-passkey-options='".$this->escape((string) $options)."'".$attributes).$hidden.$this->parse($this->template[$action]['body'], $vars).'</form>';
	}

	/**
	 * @param string $id
	 * @param string $action
	 * @param string $attributes more attributes, already escaped, each with a leading space
	 * @return string the opening tag, the e-token and the action
	 */
	private function formTag($id, $action, $attributes)
	{
		return "<form id='".$id."' method='post' action='".$this->escape($this->address())."'".$attributes.">"
			.$this->hidden('e-token', $this->formToken)
			.$this->hidden('passkey_action', $action);
	}

	/**
	 * @param string $name
	 * @param string $value
	 * @return string
	 */
	private function hidden($name, $value)
	{
		return "<input type='hidden' name='".$name."' value='".$this->escape($value)."' />";
	}

	/**
	 * @param string $view 'list', 'create', 'rename', 'remove' or 'signin'
	 * @param callable $draw returns the body's HTML once the theme's header is out
	 * @param string $mode the box's table style mode
	 * @return Page
	 */
	private function page($view, callable $draw, $mode = 'passkeys')
	{
		$caption = (string) $this->template[$view]['caption'];
		$page = new Page($caption, $draw);

		return $page->withCaption($caption, $mode);
	}

	/**
	 * @param string $markup
	 * @param array<string, string> $vars HTML
	 * @return string
	 */
	private function parse($markup, array $vars = array())
	{
		return (string) call_user_func($this->parse, (string) $markup, $vars);
	}

	/**
	 * @param string $key
	 * @return string
	 */
	private function text($key)
	{
		return (string) $this->template['texts'][$key];
	}

	/**
	 * @param string $name
	 * @return string
	 */
	private function name($name)
	{
		return '<bdi>'.$this->escape($name).'</bdi>';
	}

	/**
	 * @param string $text
	 * @return string safe in an element or a quoted attribute, with no brace left for a later pass to read as a shortcode
	 */
	private function escape($text)
	{
		return str_replace('{', '&#123;', htmlspecialchars((string) $text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'));
	}
}
