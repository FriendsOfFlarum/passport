<?php

/*
 * This file is part of fof/passport.
 *
 * Copyright (c) FriendsOfFlarum.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace FoF\Passport;

use League\OAuth2\Client\Provider\ResourceOwnerInterface;
use League\OAuth2\Client\Tool\ArrayAccessorTrait;

class ResourceOwner implements ResourceOwnerInterface
{
    use ArrayAccessorTrait;

    /**
     * Field names set by other extensions with {@see setFields()}. Names configured in the admin settings win.
     *
     * @var array<string, string>
     */
    public static $fields = [];

    /**
     * @param array<mixed>          $response
     * @param array<string, string> $fieldNames field names keyed by `id`, `email`, `name` and `avatar`; dot
     *                                          notation reads nested values
     */
    public function __construct(
        private array $response = [],
        private array $fieldNames = []
    ) {
    }

    /**
     * Only an integer or a non-empty string: a boolean or a float could give several users the same ID, and core
     * doesn't link an account whose ID is 0. Always a string, so that every lookup of the link compares it as one.
     */
    public function getId(): ?string
    {
        $id = $this->get('id');

        return (is_int($id) || is_string($id)) && !in_array((string) $id, ['', '0'], true) ? (string) $id : null;
    }

    public function getEmail(): ?string
    {
        return $this->string($this->get('email'));
    }

    public function getName(): ?string
    {
        return $this->string($this->get('name'));
    }

    /**
     * Core fails the whole sign-up over an avatar URL that isn't an absolute http(s) URL.
     */
    public function getAvatarUrl(): ?string
    {
        if (!$this->key('avatar')) {
            return null;
        }

        $url = $this->string($this->get('avatar'));

        if ($url === null || filter_var($url, FILTER_VALIDATE_URL) === false) {
            return null;
        }

        return in_array(strtolower((string) parse_url($url, PHP_URL_SCHEME)), ['http', 'https'], true) ? $url : null;
    }

    public function toArray(): array
    {
        return $this->response;
    }

    /**
     * @param array<string, string> $fields
     */
    public static function setFields(array $fields = []): void
    {
        static::$fields = $fields;
    }

    protected function get(string $field): mixed
    {
        return $this->getValueByKey($this->response, $this->key($field) ?: $field);
    }

    protected function key(string $field): string
    {
        return ($this->fieldNames[$field] ?? '') ?: (static::$fields[$field] ?? '');
    }

    protected function string(mixed $value): ?string
    {
        return is_scalar($value) && (string) $value !== '' ? (string) $value : null;
    }
}
