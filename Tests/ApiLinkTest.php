<?php

namespace Modules\LinkedConversations\Tests;

use App\Conversation;
use App\Thread;
use Modules\ApiWebhooks\Entities\ApiKey;
use Modules\LinkedConversations\Entities\ConversationLink;
use Modules\LinkedConversations\Services\Timeline;

class ApiLinkTest extends ApiTestCase
{
    public function test_links_and_answers_201()
    {
        $mailbox = $this->mailbox();
        $a = $this->conversation($mailbox);
        $b = $this->conversation($mailbox, ['subject' => 'Return tracking']);

        $response = $this->postJson($this->url($a->id), ['conversationId' => $b->id], $this->globalHeaders());

        $response->assertStatus(201);
        $this->assertSame($b->id, $this->jsonPath($response, 'id'));
        $this->assertSame((int) $b->number, $this->jsonPath($response, 'number'));
        $this->assertSame('Return tracking', $this->jsonPath($response, 'subject'));
        $this->assertSame('api', $this->jsonPath($response, 'source'));
        $this->assertNull($this->jsonPath($response, 'createdByUserId'));
        $this->assertSame('api', ConversationLink::pair($a->id, $b->id)->source);
        $this->assertSame(1, $this->timelineEntries($a, Timeline::EVENT_LINKED));
        $this->assertSame(1, $this->timelineEntries($b, Timeline::EVENT_LINKED));
    }

    public function test_relinking_answers_200_without_new_entries()
    {
        $mailbox = $this->mailbox();
        $a = $this->conversation($mailbox);
        $b = $this->conversation($mailbox);

        $this->postJson($this->url($a->id), ['conversationId' => $b->id], $this->globalHeaders())->assertStatus(201);
        $response = $this->postJson($this->url($b->id), ['conversationId' => $a->id], $this->globalHeaders());

        $response->assertStatus(200);
        $this->assertSame($a->id, $this->jsonPath($response, 'id'));
        $this->assertSame(1, ConversationLink::where('conversation_id', $a->id)->count());
        $this->assertSame(1, $this->timelineEntries($a, Timeline::EVENT_LINKED));
        $this->assertSame(1, $this->timelineEntries($b, Timeline::EVENT_LINKED));
    }

    public function test_global_key_entry_uses_api_text()
    {
        $mailbox = $this->mailbox();
        $a = $this->conversation($mailbox);
        $b = $this->conversation($mailbox);

        $this->postJson($this->url($a->id), ['conversationId' => $b->id], $this->globalHeaders())->assertStatus(201);

        $item = $this->lineItem($a);
        $this->assertNull($item->created_by_user_id);
        $number = '<a href="'.e($b->url()).'">#'.$b->number.'</a>';
        $this->assertSame('Linked with '.$number.' via the API', $item->getActionText('', true, false, null, ''));
    }

    public function test_personal_key_entry_names_the_user()
    {
        $mailbox = $this->mailbox();
        $user = $this->apiUser([$mailbox]);
        $a = $this->conversation($mailbox);
        $b = $this->conversation($mailbox);

        $response = $this->postJson($this->url($a->id), ['conversationId' => $b->id], $this->personalHeaders($user));

        $response->assertStatus(201);
        $this->assertSame((int) $user->id, $this->jsonPath($response, 'createdByUserId'));
        $item = $this->lineItem($b);
        $this->assertSame((int) $user->id, (int) $item->created_by_user_id);
        $number = '<a href="'.e($a->url()).'">#'.$a->number.'</a>';
        $this->assertSame('Jörn linked this conversation with '.$number, $item->getActionText('', true, false, null, 'Jörn'));
    }

    /**
     * @dataProvider apiTexts
     */
    public function test_api_texts_in_english_and_german($event, $english, $german)
    {
        $mailbox = $this->mailbox();
        $a = $this->conversation($mailbox);
        $b = $this->conversation($mailbox);
        $item = Timeline::record($event, $a, $b, null, Timeline::VIA_API);
        $number = '<a href="'.e($b->url()).'">#'.$b->number.'</a>';

        $this->assertSame(str_replace(':number', $number, $english), $item->getActionText('', true, false, null, ''));

        app()->setLocale('de');
        $this->assertSame(str_replace(':number', $number, $german), $item->getActionText('', true, false, null, ''));
    }

    public static function apiTexts()
    {
        return [
            ['linked', 'Linked with :number via the API', 'Über die API mit :number verknüpft'],
            ['unlinked', 'Unlinked from :number via the API', 'Verknüpfung mit :number über die API gelöst'],
            ['created_linked', 'Linked conversation :number created via the API', 'Verknüpftes Gespräch :number über die API angelegt'],
            ['created_from', 'Created via the API from :number', 'Über die API aus :number angelegt'],
        ];
    }

    public function test_rejects_self_draft_unknown_and_invalid_body()
    {
        $mailbox = $this->mailbox();
        $a = $this->conversation($mailbox);
        $draft = $this->conversation($mailbox, ['state' => Conversation::STATE_DRAFT]);
        $headers = $this->globalHeaders();

        $response = $this->postJson($this->url($a->id), ['conversationId' => $a->id], $headers);
        $response->assertStatus(400);
        $this->assertSame('A conversation can not be linked with itself', $this->errorMessage($response));

        $response = $this->postJson($this->url($a->id), ['conversationId' => $draft->id], $headers);
        $response->assertStatus(400);
        $this->assertSame('Drafts can not be linked', $this->errorMessage($response));

        $response = $this->postJson($this->url($draft->id), ['conversationId' => $a->id], $headers);
        $response->assertStatus(400);
        $this->assertSame('Drafts can not be linked', $this->errorMessage($response));

        $response = $this->postJson($this->url($a->id), ['conversationId' => 999999999], $headers);
        $response->assertStatus(400);
        $this->assertSame('Conversation 999999999 not found', $this->errorMessage($response));

        foreach ([[], ['conversationId' => 'abc'], ['conversationId' => 0], ['conversationId' => [5]]] as $body) {
            $response = $this->postJson($this->url($a->id), $body, $headers);
            $response->assertStatus(400);
            $this->assertSame('conversationId', $this->jsonPath($response, '_embedded.errors.0.path'));
            $this->assertSame('conversationId must be a conversation id', $this->errorMessage($response));
        }

        $this->assertSame(0, ConversationLink::where('conversation_id', $a->id)->orWhere('linked_conversation_id', $a->id)->count());
    }

    public function test_accepts_a_numeric_string_id()
    {
        $mailbox = $this->mailbox();
        $a = $this->conversation($mailbox);
        $b = $this->conversation($mailbox);

        $this->postJson($this->url($a->id), ['conversationId' => (string) $b->id], $this->globalHeaders())->assertStatus(201);

        $this->assertNotNull(ConversationLink::pair($a->id, $b->id));
    }

    public function test_mailbox_restricted_key_can_not_link_outside()
    {
        $m1 = $this->mailbox();
        $m2 = $this->mailbox();
        $user = $this->apiUser([$m1, $m2]);
        $a = $this->conversation($m1);
        $b = $this->conversation($m2);

        $response = $this->postJson($this->url($a->id), ['conversationId' => $b->id], $this->personalHeaders($user, ApiKey::ABILITY_WRITE, [$m1->id]));

        $response->assertStatus(400);
        $this->assertSame('Conversation '.$b->id.' not found', $this->errorMessage($response));
        $this->assertNull(ConversationLink::pair($a->id, $b->id));
    }

    public function test_read_only_key_can_not_link()
    {
        $mailbox = $this->mailbox();
        $user = $this->apiUser([$mailbox]);
        $a = $this->conversation($mailbox);
        $b = $this->conversation($mailbox);

        $response = $this->postJson($this->url($a->id), ['conversationId' => $b->id], $this->personalHeaders($user, ApiKey::ABILITY_READ));

        $response->assertStatus(403);
        $this->assertNull(ConversationLink::pair($a->id, $b->id));
    }

    public function test_unknown_path_conversation_is_404()
    {
        $b = $this->conversation($this->mailbox());

        $response = $this->postJson($this->url(999999999), ['conversationId' => $b->id], $this->globalHeaders());

        $response->assertStatus(404);
        $this->assertSame('Not Found', $this->jsonPath($response, 'message'));
    }

    private function lineItem(Conversation $conversation)
    {
        return Thread::where('conversation_id', $conversation->id)
            ->where('type', Thread::TYPE_LINEITEM)
            ->where('action_type', Timeline::ACTION_TYPE)
            ->first();
    }
}
