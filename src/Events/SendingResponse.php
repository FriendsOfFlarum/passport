<?php

/*
 * This file is part of fof/passport.
 *
 * Copyright (c) FriendsOfFlarum.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace FoF\Passport\Events;

use League\OAuth2\Client\Provider\ResourceOwnerInterface;
use Psr\Http\Message\ResponseInterface;

class SendingResponse
{
    /**
     * @var ResponseInterface
     */
    public $response;

    public function __construct(ResponseInterface &$response, public ResourceOwnerInterface $user, public string $token)
    {
        $this->response = &$response;
    }
}
