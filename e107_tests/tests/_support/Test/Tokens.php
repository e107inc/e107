<?php
namespace Test;

/**
 * Reads token_get_all() output for the tests that read source: what is next to a token past whitespace and comments, and what a token declares or calls.
 */
final class Tokens
{
	/**
	 * @param array|string $token
	 * @return bool whether the token is neither whitespace nor a comment
	 */
	public static function isCode($token)
	{
		return !is_array($token) || !in_array($token[0], array(T_WHITESPACE, T_COMMENT, T_DOC_COMMENT), true);
	}

	/**
	 * @param array|string|null $token
	 * @return int|string|null the token's id, or the character a one-character token is
	 */
	public static function id($token)
	{
		return is_array($token) ? $token[0] : $token;
	}

	/**
	 * @param array|string|null $token
	 * @return string|null the source text the token covers
	 */
	private static function text($token)
	{
		return is_array($token) ? $token[1] : $token;
	}

	/**
	 * @param array|string $token
	 * @return bool whether the token opens a brace, counting the `{$` and `${` that open one inside a string
	 */
	public static function opensBrace($token)
	{
		return $token === '{' || (is_array($token) && in_array($token[0], array(T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES), true));
	}

	/**
	 * @param array $tokens
	 * @param int $i
	 * @param int $direction 1 for the next token, -1 for the previous
	 * @return array|string|null the nearest token that is not whitespace or a comment
	 */
	public static function neighbour(array $tokens, $i, $direction)
	{
		$index = self::neighbourIndex($tokens, $i, $direction);

		return $index === null ? null : $tokens[$index];
	}

	/**
	 * @param array $tokens
	 * @param int $i
	 * @param int $direction 1 for the next token, -1 for the previous
	 * @return int|null the index of {@see Tokens::neighbour()}
	 */
	public static function neighbourIndex(array $tokens, $i, $direction)
	{
		for ($j = $i + $direction; isset($tokens[$j]); $j += $direction)
		{
			if (self::isCode($tokens[$j]))
			{
				return $j;
			}
		}

		return null;
	}

	/**
	 * @param array $tokens
	 * @param int $i index of a class or function keyword
	 * @return string|null the name it declares, a method's even when it is a keyword such as list; null for `::class`, an anonymous class or a closure
	 */
	public static function declaredName(array $tokens, $i)
	{
		$name = self::neighbourIndex($tokens, $i, 1);

		if ($name !== null && self::text($tokens[$name]) === '&')
		{
			$name = self::neighbourIndex($tokens, $name, 1);
		}

		if ($name === null || !is_array($tokens[$name]))
		{
			return null;
		}

		return $tokens[$name][0] === T_STRING || ($tokens[$i][0] === T_FUNCTION && self::neighbour($tokens, $name, 1) === '(') ? $tokens[$name][1] : null;
	}

	/**
	 * @param string $source
	 * @param string $className
	 * @return string|null the named class's declaration, from its `class` keyword to its closing brace
	 */
	public static function classSource($source, $className)
	{
		$tokens = token_get_all($source);

		foreach ($tokens as $i => $token)
		{
			if (self::id($token) !== T_CLASS || self::declaredName($tokens, $i) !== $className)
			{
				continue;
			}

			$text = '';
			$depth = 0;

			for ($j = $i; isset($tokens[$j]); $j++)
			{
				$text .= self::text($tokens[$j]);

				if (self::opensBrace($tokens[$j]))
				{
					$depth++;
				}
				elseif ($tokens[$j] === '}' && --$depth === 0)
				{
					return $text;
				}
			}

			return null;
		}

		return null;
	}

	/**
	 * Define a class from a file that cannot be included, such as install.php, under another name.
	 *
	 * @param string $file
	 * @param string $className
	 * @param string $alias
	 * @return bool whether the alias is defined, false when the file declares no such class
	 */
	public static function defineClassAs($file, $className, $alias)
	{
		if (class_exists($alias, false))
		{
			return true;
		}

		$source = self::classSource(file_get_contents($file), $className);

		if ($source === null)
		{
			return false;
		}

		eval(preg_replace('/\bclass\s+' . preg_quote($className, '/') . '\b/', 'class ' . $alias, $source, 1));

		return true;
	}

	/**
	 * A name a PHP 8 attribute gives, such as the Sleep of `#[Sleep(1)]`, reads as a call.
	 *
	 * @param array $tokens
	 * @param int $i
	 * @return string|null the lower-cased name of the global function $tokens[$i] calls; null for a method, a declaration, an instantiation or a function of another namespace
	 */
	public static function calledFunction(array $tokens, $i)
	{
		if (!is_array($tokens[$i]) || !in_array($tokens[$i][0], self::nameIds(), true) || self::neighbour($tokens, $i, 1) !== '(')
		{
			return null;
		}

		list($start, $name) = self::nameAt($tokens, $i);
		$parts = explode('\\', preg_replace('/^\\\\?(?:namespace\\\\)?/i', '', $name));
		$previous = self::neighbourIndex($tokens, $start, -1);
		$before = $previous === null ? null : $tokens[$previous];

		if (self::text($before) === '&')
		{
			$before = self::neighbour($tokens, $previous, -1);
		}

		if (count($parts) > 1 || in_array(self::id($before), array_merge(self::memberOperators(), array(T_FUNCTION, T_NEW)), true))
		{
			return null;
		}

		return strtolower($parts[0]);
	}

	/**
	 * @param array $tokens
	 * @param int $i
	 * @return string|null the lower-cased name of the method $tokens[$i] calls, on an object, through the nullsafe operator or statically
	 */
	public static function calledMethod(array $tokens, $i)
	{
		if (self::id($tokens[$i]) !== T_STRING || self::neighbour($tokens, $i, 1) !== '('
			|| !in_array(self::id(self::neighbour($tokens, $i, -1)), self::memberOperators(), true))
		{
			return null;
		}

		return strtolower($tokens[$i][1]);
	}

	/**
	 * @return array the token ids that put a method name after an object or a class on this PHP
	 */
	private static function memberOperators()
	{
		$ids = array(T_OBJECT_OPERATOR, T_DOUBLE_COLON);

		if (defined('T_NULLSAFE_OBJECT_OPERATOR'))
		{
			$ids[] = T_NULLSAFE_OBJECT_OPERATOR;
		}

		return $ids;
	}

	/**
	 * @return array the token ids a called name can carry on this PHP
	 */
	private static function nameIds()
	{
		$ids = array(T_STRING);

		if (defined('T_NAME_FULLY_QUALIFIED'))
		{
			$ids[] = T_NAME_FULLY_QUALIFIED;
			$ids[] = T_NAME_QUALIFIED;
			$ids[] = T_NAME_RELATIVE;
		}

		return $ids;
	}

	/**
	 * @param array $tokens
	 * @param int $i index of a name token
	 * @return array the index the name starts at, then the name as written, its separators and segments gathered on PHP before 8, which reads them as tokens of their own
	 */
	private static function nameAt(array $tokens, $i)
	{
		$start = $i;
		$name = $tokens[$i][1];

		while (($separator = self::neighbourIndex($tokens, $start, -1)) !== null && self::id($tokens[$separator]) === T_NS_SEPARATOR)
		{
			$start = $separator;
			$name = '\\'.$name;
			$segment = self::neighbourIndex($tokens, $separator, -1);

			if ($segment === null || !in_array(self::id($tokens[$segment]), array(T_STRING, T_NAMESPACE), true))
			{
				break;
			}

			$start = $segment;
			$name = $tokens[$segment][1].$name;
		}

		return array($start, $name);
	}

	/**
	 * @param array $tokens
	 * @param int $i index of a name token
	 * @return bool whether $tokens[$i] is a method called on a variable other than $this, which is how a Cest reaches a module
	 */
	public static function isCalledOnAnActor(array $tokens, $i)
	{
		$arrow = self::neighbourIndex($tokens, $i, -1);

		if ($arrow === null || !is_array($tokens[$arrow]) || $tokens[$arrow][0] !== T_OBJECT_OPERATOR)
		{
			return false;
		}

		$object = self::neighbour($tokens, $arrow, -1);

		return is_array($object) && $object[0] === T_VARIABLE && $object[1] !== '$this';
	}
}
