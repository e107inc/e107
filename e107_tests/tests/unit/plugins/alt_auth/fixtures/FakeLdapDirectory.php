<?php

/*
 * Stands in for PHP's LDAP extension with a directory of one member, for a child process on a PHP without it.
 *
 * It matches a name as directories do: "*" is any text, "\2a" is a star, and capital letters, repeated spaces and the accent of an "e" make no difference. Any principal name in its domain has the one password.
 */

const LDAP_OPT_PROTOCOL_VERSION = 17;

const LDAP_ESCAPE_FILTER = 1;

const FAKE_LDAP_NAME = 'ann example';

const FAKE_LDAP_DN = 'uid=ann example,dc=e107help,dc=test';

const FAKE_LDAP_PASSWORD = 'p7ld-secret';

/** @var string[] $fakeLdapFilters each filter the directory was searched with */
$fakeLdapFilters = array();

/** @var string $fakeLdapNameReaders who may read a member's name: 'everyone', 'the member' or 'nobody' */
$fakeLdapNameReaders = 'everyone';

/** @var string|null $fakeLdapBoundAs */
$fakeLdapBoundAs = null;

function ldap_connect($host = null)
{
	return $host;
}

function ldap_set_option($connection, $option, $value)
{
	return true;
}

function ldap_unbind($connection)
{
	return true;
}

function ldap_errno($connection)
{
	return 49;
}

function ldap_error($connection)
{
	return 'Invalid credentials';
}

function ldap_bind($connection, $dn = null, $password = null)
{
	$GLOBALS['fakeLdapBoundAs'] = $dn;
	$isKnown = $dn === FAKE_LDAP_DN || substr((string) $dn, -14) === '@e107help.test';

	return $dn === null || ($password === FAKE_LDAP_PASSWORD && $isKnown);
}

function ldap_escape($value, $ignore = '', $flags = 0)
{
	return str_replace(array('\\', '*', '(', ')', "\0"), array('\5c', '\2a', '\28', '\29', '\00'), $value);
}

function ldap_search($connection, $base, $filter, $attributes = array())
{
	$GLOBALS['fakeLdapFilters'][] = $filter;

	if (!preg_match('/(uid|cn|userprincipalname)=([^)]*)/', $filter, $match))
	{
		return false;
	}

	$held = FAKE_LDAP_NAME . ($match[1] === 'userprincipalname' ? '@e107help.test' : '');
	$pattern = str_replace('\*', '.*', preg_quote(fakeLdapFold($match[2]), '/'));
	$pattern = preg_replace_callback('/\\\\\\\\([0-9a-f]{2})/', function ($escaped) { return preg_quote(chr(hexdec($escaped[1])), '/'); }, $pattern);

	return array($match[1], preg_match('/^' . $pattern . '$/', $held) ? 1 : 0);
}

function ldap_read($connection, $dn, $filter, $attributes = array())
{
	return array($attributes[0], $dn === FAKE_LDAP_DN ? 1 : 0);
}

function ldap_get_entries($connection, $result)
{
	list($attribute, $count) = $result;
	if (!$count)
	{
		return array('count' => 0);
	}

	$entry = array('mail' => array('count' => 1, 0 => 'ann@e107help.test'), 0 => 'mail', 'count' => 1, 'dn' => FAKE_LDAP_DN);
	$readers = $GLOBALS['fakeLdapNameReaders'];
	if ($readers === 'everyone' || ($readers === 'the member' && $GLOBALS['fakeLdapBoundAs'] === FAKE_LDAP_DN))
	{
		$entry = array($attribute => array('count' => 1, 0 => 'Ann Example'), 1 => $attribute, 'count' => 2) + $entry;
	}

	return array('count' => 1, 0 => $entry);
}

function fakeLdapFold($value)
{
	return trim(preg_replace('/ +/', ' ', strtolower(str_replace("\xC3\xA9", 'e', $value))));
}
