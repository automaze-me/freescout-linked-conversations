<?php

namespace Modules\LinkedConversations\Tests;

use App\Conversation;
use Modules\LinkedConversations\Entities\ConversationLink;

class ApiListTest extends ApiTestCase
{
    public function test_lists_linked_conversations_from_both_sides()
    {
        $user = $this->user();
        $mailbox = $this->mailbox();
        $a = $this->conversation($mailbox);
        $b = $this->conversation($mailbox, ['subject' => 'Fulfiller follow-up']);
        $c = $this->conversation($mailbox);
        ConversationLink::link($a->id, $b->id, ConversationLink::SOURCE_MANUAL, $user->id);
        ConversationLink::link($c->id, $a->id, ConversationLink::SOURCE_FORWARD);

        $response = $this->getJson($this->url($a->id), $this->globalHeaders());

        $response->assertStatus(200);
        $list = $this->jsonPath($response, '_embedded.linked_conversations');
        $this->assertCount(2, $list);
        $this->assertSame([$b->id, $c->id], array_column($list, 'id'));

        $entry = $list[0];
        $this->assertSame((int) $b->number, $entry['number']);
        $this->assertSame('Fulfiller follow-up', $entry['subject']);
        $this->assertSame((int) $mailbox->id, $entry['mailboxId']);
        $this->assertSame('active', $entry['status']);
        $this->assertSame('published', $entry['state']);
        $this->assertSame('manual', $entry['source']);
        $this->assertSame((int) $user->id, $entry['createdByUserId']);
        $this->assertMatchesRegularExpression('/^\d{4}-\d\d-\d\dT\d\d:\d\d:\d\dZ$/', $entry['createdAt']);
        $this->assertSame('forward', $list[1]['source']);
        $this->assertNull($list[1]['createdByUserId']);
    }

    public function test_leaves_out_drafts_and_keeps_trashed()
    {
        $mailbox = $this->mailbox();
        $a = $this->conversation($mailbox);
        $draft = $this->conversation($mailbox, ['state' => Conversation::STATE_DRAFT]);
        $trashed = $this->conversation($mailbox, ['state' => Conversation::STATE_DELETED]);
        ConversationLink::link($a->id, $draft->id, ConversationLink::SOURCE_MANUAL);
        ConversationLink::link($a->id, $trashed->id, ConversationLink::SOURCE_MANUAL);

        $response = $this->getJson($this->url($a->id), $this->globalHeaders());

        $response->assertStatus(200);
        $list = $this->jsonPath($response, '_embedded.linked_conversations');
        $this->assertSame([$trashed->id], array_column($list, 'id'));
        $this->assertSame('deleted', $list[0]['state']);
    }

    public function test_answers_an_empty_list_without_links()
    {
        $a = $this->conversation($this->mailbox());

        $response = $this->getJson($this->url($a->id), $this->globalHeaders());

        $response->assertStatus(200);
        $this->assertSame([], $this->jsonPath($response, '_embedded.linked_conversations'));
    }

    public function test_unknown_conversation_is_404()
    {
        $response = $this->getJson($this->url(999999999), $this->globalHeaders());

        $response->assertStatus(404);
        $this->assertSame('Not Found', $this->jsonPath($response, 'message'));
    }

    public function test_personal_key_without_access_is_403()
    {
        $own = $this->mailbox();
        $foreign = $this->mailbox();
        $user = $this->apiUser([$own]);
        $conversation = $this->conversation($foreign);

        $response = $this->getJson($this->url($conversation->id), $this->personalHeaders($user));

        $response->assertStatus(403);
        $this->assertSame(
            'Forbidden: API key owner is not permitted to access this conversation',
            $this->jsonPath($response, 'message')
        );
    }

    public function test_personal_key_sees_only_accessible_links()
    {
        $m1 = $this->mailbox();
        $m2 = $this->mailbox();
        $user = $this->apiUser([$m1]);
        $a = $this->conversation($m1);
        $b = $this->conversation($m1);
        $x = $this->conversation($m2);
        ConversationLink::link($a->id, $b->id, ConversationLink::SOURCE_MANUAL);
        ConversationLink::link($a->id, $x->id, ConversationLink::SOURCE_MANUAL);

        $response = $this->getJson($this->url($a->id), $this->personalHeaders($user));

        $response->assertStatus(200);
        $this->assertSame([$b->id], array_column($this->jsonPath($response, '_embedded.linked_conversations'), 'id'));
    }

    public function test_requires_api_key()
    {
        $a = $this->conversation($this->mailbox());

        $this->getJson($this->url($a->id))->assertStatus(401);
    }
}
