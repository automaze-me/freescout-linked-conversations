<?php

namespace Modules\LinkedConversations\Tests;

use App\User;
use Modules\ApiWebhooks\Entities\ApiKey;

/**
 * Base for the API tests. They need the API & Webhooks module active in the
 * testing database (row in its modules table plus the module's migrations).
 */
abstract class ApiTestCase extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        if (!\Module::isActive('apiwebhooks')) {
            $this->markTestSkipped('The apiwebhooks module must be active in the testing database.');
        }
    }

    protected function globalHeaders()
    {
        return ['X-FreeScout-API-Key' => \ApiWebhooks::getApiKey()];
    }

    protected function personalHeaders(User $user, $ability = ApiKey::ABILITY_WRITE, ?array $mailboxes = null)
    {
        $key = ApiKey::generateFor($user->id, 'test', $ability, $mailboxes);

        return ['X-FreeScout-API-Key' => $key['token']];
    }

    /**
     * A non-admin user allowed to use personal API keys, with access to the
     * given mailboxes.
     */
    protected function apiUser(array $mailboxes)
    {
        $user = factory(User::class)->create([
            'role'        => User::ROLE_USER,
            'permissions' => [ApiKey::PERM_API_ACCESS => true],
        ]);
        foreach ($mailboxes as $mailbox) {
            $mailbox->users()->attach($user->id);
        }

        return $user;
    }

    /**
     * assertJson() and TestResponse::json($key) are broken under the PHPUnit
     * version shipped with FreeScout; read the decoded body instead.
     */
    protected function jsonPath($response, $key)
    {
        return data_get($response->json(), $key);
    }

    protected function errorMessage($response)
    {
        return $this->jsonPath($response, '_embedded.errors.0.message');
    }

    protected function url($conversation_id, $other_id = null)
    {
        return '/api/conversations/'.$conversation_id.'/linked_conversations'.($other_id ? '/'.$other_id : '');
    }
}
