<?php

namespace Modules\LinkedConversations\Tests;

use App\Thread;
use Modules\LinkedConversations\Entities\ConversationLink;
use Modules\LinkedConversations\Services\Timeline;

class ApiUnlinkTest extends ApiTestCase
{
    public function test_unlinks_and_answers_204()
    {
        $mailbox = $this->mailbox();
        $a = $this->conversation($mailbox);
        $b = $this->conversation($mailbox);
        ConversationLink::link($a->id, $b->id, ConversationLink::SOURCE_MANUAL);

        $response = $this->deleteJson($this->url($b->id, $a->id), [], $this->globalHeaders());

        $response->assertStatus(204);
        $this->assertSame('', $response->getContent());
        $this->assertNull(ConversationLink::pair($a->id, $b->id));
        $this->assertSame(1, $this->timelineEntries($a, Timeline::EVENT_UNLINKED));
        $this->assertSame(1, $this->timelineEntries($b, Timeline::EVENT_UNLINKED));
        $item = Thread::where('conversation_id', $a->id)->where('action_type', Timeline::ACTION_TYPE)->first();
        $number = '<a href="'.e($b->url()).'">#'.$b->number.'</a>';
        $this->assertSame('Unlinked from '.$number.' via the API', $item->getActionText('', true, false, null, ''));
    }

    public function test_unlinking_twice_answers_204_without_entries()
    {
        $mailbox = $this->mailbox();
        $a = $this->conversation($mailbox);
        $b = $this->conversation($mailbox);
        ConversationLink::link($a->id, $b->id, ConversationLink::SOURCE_MANUAL);

        $this->deleteJson($this->url($a->id, $b->id), [], $this->globalHeaders())->assertStatus(204);
        $this->deleteJson($this->url($a->id, $b->id), [], $this->globalHeaders())->assertStatus(204);

        $this->assertSame(1, $this->timelineEntries($a, Timeline::EVENT_UNLINKED));
        $this->assertSame(1, $this->timelineEntries($b, Timeline::EVENT_UNLINKED));
    }

    public function test_personal_key_names_the_user()
    {
        $mailbox = $this->mailbox();
        $user = $this->apiUser([$mailbox]);
        $a = $this->conversation($mailbox);
        $b = $this->conversation($mailbox);
        ConversationLink::link($a->id, $b->id, ConversationLink::SOURCE_MANUAL);

        $this->deleteJson($this->url($a->id, $b->id), [], $this->personalHeaders($user))->assertStatus(204);

        $item = Thread::where('conversation_id', $a->id)->where('action_type', Timeline::ACTION_TYPE)->first();
        $this->assertSame((int) $user->id, (int) $item->created_by_user_id);
    }

    public function test_unknown_or_forbidden_ids()
    {
        $m1 = $this->mailbox();
        $m2 = $this->mailbox();
        $user = $this->apiUser([$m1]);
        $a = $this->conversation($m1);
        $b = $this->conversation($m1);
        $x = $this->conversation($m2);
        ConversationLink::link($a->id, $b->id, ConversationLink::SOURCE_MANUAL);
        ConversationLink::link($a->id, $x->id, ConversationLink::SOURCE_MANUAL);

        $this->deleteJson($this->url(999999999, $a->id), [], $this->globalHeaders())->assertStatus(404);
        $this->deleteJson($this->url($a->id, 999999999), [], $this->globalHeaders())->assertStatus(404);

        $personal = $this->personalHeaders($user);
        $this->deleteJson($this->url($x->id, $a->id), [], $personal)->assertStatus(403);
        $this->deleteJson($this->url($a->id, $x->id), [], $personal)->assertStatus(403);

        $this->assertNotNull(ConversationLink::pair($a->id, $b->id));
        $this->assertNotNull(ConversationLink::pair($a->id, $x->id));
    }
}
