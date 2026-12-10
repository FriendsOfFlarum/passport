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

    public function getId(): mixed
    {
        return $this->get('id');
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
     * Only read when an avatar field is configured, and only an absolute http(s) URL: core rejects anything else and
     * would fail the sign-up.
     */
    public function getAvatarUrl(): ?string
    {
        if (!$this->key('avatar')) {
            return null;
        }

        $url = $this->string($this->get('avatar'));

        return $url !== null && preg_match('~^https?://[^/?#\s]+~i', $url) ? $url : null;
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
