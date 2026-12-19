<?php

namespace Modules\LinkedConversations\Tests;

use App\Conversation;
use App\Thread;
use Modules\LinkedConversations\Entities\ConversationLink;
use Modules\LinkedConversations\Services\Timeline;

/**
 * linkedConversations on POST /api/conversations. No Bus::fake(): this
 * Laravel version's BusFake breaks the sync-queued listeners of the create
 * flow.
 */
class ApiCreateTest extends ApiTestCase
{
    public function test_links_on_create()
    {
        $mailbox = $this->mailbox();
        $a = $this->conversation($mailbox);
        $b = $this->conversation($mailbox);

        $response = $this->create($mailbox, [$a->id, $b->id]);

        $response->assertStatus(201);
        $new = Conversation::find($this->newId($response));
        $this->assertNotNull($new);
        $this->assertSame('created', ConversationLink::pair($new->id, $a->id)->source);
        $this->assertSame('created', ConversationLink::pair($new->id, $b->id)->source);
        $this->assertSame(2, $this->timelineEntries($new, Timeline::EVENT_CREATED_FROM));
        $this->assertSame(1, $this->timelineEntries($a, Timeline::EVENT_CREATED_LINKED));
        $this->assertSame(1, $this->timelineEntries($b, Timeline::EVENT_CREATED_LINKED));

        $item = Thread::where('conversation_id', $new->id)->where('action_type', Timeline::ACTION_TYPE)->first();
        $this->assertStringContainsString('via the API', $item->getActionText('', true, false, null, ''));
    }

    public function test_announce_repeat_adds_nothing()
    {
        $mailbox = $this->mailbox();
        $a = $this->conversation($mailbox);
        $response = $this->create($mailbox, [$a->id]);
        $response->assertStatus(201);
        $new = Conversation::find($this->newId($response));

        // conversation.created_by_user repeats this after the undo timeout.
        Timeline::announceCreated($new);

        $this->assertSame(1, $this->timelineEntries($new, Timeline::EVENT_CREATED_FROM));
        $this->assertSame(1, $this->timelineEntries($a, Timeline::EVENT_CREATED_LINKED));
    }

    public function test_duplicate_and_string_ids_link_once()
    {
        $mailbox = $this->mailbox();
        $a = $this->conversation($mailbox);

        $response = $this->create($mailbox, [$a->id, (string) $a->id]);

        $response->assertStatus(201);
        $new_id = $this->newId($response);
        $this->assertSame(1, ConversationLink::where('linked_conversation_id', $new_id)->count());
        $this->assertSame(1, $this->timelineEntries($a, Timeline::EVENT_CREATED_LINKED));
    }

    public function test_bad_id_creates_nothing()
    {
        $mailbox = $this->mailbox();
        $a = $this->conversation($mailbox);

        $response = $this->create($mailbox, [$a->id, 999999999], 'Bad id create');

        $response->assertStatus(400);
        $this->assertSame('linkedConversations', $this->jsonPath($response, '_embedded.errors.0.path'));
        $this->assertSame('Conversation 999999999 not found', $this->errorMessage($response));
        $this->assertSame(0, Conversation::where('subject', 'Bad id create')->count());
        $this->assertSame(0, ConversationLink::where('conversation_id', $a->id)->count());
    }

    public function test_draft_target_and_draft_state_are_rejected()
    {
        $mailbox = $this->mailbox();
        $a = $this->conversation($mailbox);
        $draft = $this->conversation($mailbox, ['state' => Conversation::STATE_DRAFT]);

        $response = $this->create($mailbox, [$draft->id], 'Draft target create');
        $response->assertStatus(400);
        $this->assertSame('Drafts can not be linked', $this->errorMessage($response));

        $response = $this->create($mailbox, [$a->id], 'Draft state create', ['state' => 'draft']);
        $response->assertStatus(400);
        $this->assertSame('Drafts can not be linked', $this->errorMessage($response));

        $this->assertSame(0, Conversation::whereIn('subject', ['Draft target create', 'Draft state create'])->count());
    }

    public function test_not_an_array_is_rejected()
    {
        $mailbox = $this->mailbox();
        $a = $this->conversation($mailbox);

        foreach ([(string) $a->id, ['abc'], [0], [[$a->id]]] as $value) {
            $response = $this->create($mailbox, $value, 'Invalid list create');
            $response->assertStatus(400);
            $this->assertSame('linkedConversations', $this->jsonPath($response, '_embedded.errors.0.path'));
            $this->assertSame('linkedConversations must be an array of conversation ids', $this->errorMessage($response));
        }

        $this->assertSame(0, Conversation::where('subject', 'Invalid list create')->count());
    }

    public function test_personal_key_names_the_user()
    {
        $mailbox = $this->mailbox();
        $user = $this->apiUser([$mailbox]);
        $a = $this->conversation($mailbox);

        $response = $this->create($mailbox, [$a->id], 'Personal create', [], $this->personalHeaders($user));

        $response->assertStatus(201);
        $link = ConversationLink::pair($this->newId($response), $a->id);
        $this->assertSame((int) $user->id, (int) $link->created_by_user_id);
    }

    public function test_personal_key_can_not_link_a_conversation_it_can_not_open()
    {
        $m1 = $this->mailbox();
        $m2 = $this->mailbox();
        $user = $this->apiUser([$m1]);
        $x = $this->conversation($m2);

        $response = $this->create($m1, [$x->id], 'Foreign link create', [], $this->personalHeaders($user));

        $response->assertStatus(400);
        $this->assertSame('Conversation '.$x->id.' not found', $this->errorMessage($response));
        $this->assertSame(0, Conversation::where('subject', 'Foreign link create')->count());
    }

    /**
     * The UI's hidden form field must not work through the API: it bypasses
     * the key's mailbox restriction (linkOnCreate checks only view rights).
     */
    public function test_ui_form_field_is_ignored_on_api_create()
    {
        $m1 = $this->mailbox();
        $m2 = $this->mailbox();
        $user = $this->apiUser([$m1, $m2]);
        $x = $this->conversation($m2);

        $response = $this->create($m1, null, 'Form field create', [
            'threads' => [['type' => 'message', 'text' => 'Hello fulfiller', 'user' => $user->id]],
            \Modules\LinkedConversations\Services\Actions::LINK_TO_PARAM => $x->id,
        ], $this->personalHeaders($user, \Modules\ApiWebhooks\Entities\ApiKey::ABILITY_WRITE, [$m1->id]));

        $response->assertStatus(201);
        $this->assertNull(ConversationLink::pair($this->newId($response), $x->id));
        $this->assertSame(0, $this->timelineEntries($x, Timeline::EVENT_CREATED_LINKED));
    }

    public function test_without_the_field_nothing_changes()
    {
        $mailbox = $this->mailbox();

        $response = $this->create($mailbox, null);

        $response->assertStatus(201);
        $new_id = $this->newId($response);
        $this->assertSame(0, ConversationLink::where('conversation_id', $new_id)->orWhere('linked_conversation_id', $new_id)->count());
    }

    public function test_an_empty_list_creates_without_links()
    {
        $mailbox = $this->mailbox();

        $response = $this->create($mailbox, []);

        $response->assertStatus(201);
        $this->assertSame(0, ConversationLink::where('linked_conversation_id', $this->newId($response))->count());
    }

    public function test_null_is_treated_like_a_missing_field()
    {
        $mailbox = $this->mailbox();

        $response = $this->create($mailbox, null, 'Null list create', ['linkedConversations' => null]);

        $response->assertStatus(201);
        $this->assertSame(0, ConversationLink::where('linked_conversation_id', $this->newId($response))->count());
    }

    /**
     * POST /api/conversations with one customer thread; $linked null leaves
     * the field out.
     */
    private function create($mailbox, $linked, $subject = 'Created through the API', array $extra = [], ?array $headers = null)
    {
        $email = 'lc.api.'.uniqid().'@example.com';
        $data = array_merge([
            'type'      => 'email',
            'mailboxId' => $mailbox->id,
            'subject'   => $subject,
            'customer'  => ['email' => $email],
            'threads'   => [
                ['type' => 'customer', 'text' => 'Hello', 'customer' => ['email' => $email]],
            ],
        ], $extra);
        if ($linked !== null) {
            $data['linkedConversations'] = $linked;
        }

        return $this->postJson('/api/conversations', $data, $headers ?: $this->globalHeaders());
    }

    private function newId($response)
    {
        return (int) $response->headers->get('Resource-ID');
    }
}
