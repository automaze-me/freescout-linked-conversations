# Linked Conversations — FreeScout module

Link conversations to each other, start a new conversation that is linked to the current one, and see every linked conversation with its status and assignee right in the conversation sidebar.

Typical use: a customer case is solved, but you still need to follow up with a supplier, a fulfilment partner or a colleague in another mailbox. Start a new linked conversation from the customer's conversation; both stay connected, each keeps its own status and assignee, and the follow-up can stay open long after the customer's conversation is closed.

## Screenshots

A closed customer conversation with its follow-ups in the **Linked Conversations** box. Each one shows its status, its assignee and, if it is in another mailbox, the mailbox name. The timeline shows who linked or created which conversation:

![A closed customer conversation with three linked conversations in the sidebar](docs/screenshots/conversation.png)

**Link Conversation…** finds a conversation by its number and suggests the customer's other conversations:

![The Link Conversation dialog](docs/screenshots/link-dialog.png)

**New Linked Conversation…** opens FreeScout's normal new-conversation form and links the new conversation once it is created:

![The new-conversation form with the "Will be linked to" notice](docs/screenshots/new-linked.png)

In conversation lists, a chain icon marks conversations that have links. Hover over it to see the linked numbers:

![Chain icons in the conversation list, with the tooltip of linked numbers](docs/screenshots/list.png)

## Features

- **Link Conversation…** in the conversation's "More Actions" menu: find a conversation by its number (or pick one of the customer's other conversations) and link it.
- **New Linked Conversation…**: opens FreeScout's normal new-conversation form (saved replies and all other tools work as usual) and links the new conversation to the current one when it is created. Nothing from the current conversation is sent to the recipient.
- **Sidebar box** "Linked Conversations" with number, subject, status, assignee and, when different, the mailbox of every linked conversation. Unlink with ×.
- **Forwarding links automatically**: every forward (manual or by a workflow) links the original and the forwarded conversation. Forwards made before the module was installed are linked once on activation.
- **Chain icon** in conversation lists for conversations that have links; the tooltip lists the linked numbers.
- **Timeline entries** in both conversations when conversations are linked, unlinked or created as linked.
- **API** (with the API & Webhooks module): link, unlink and list linked conversations, or link a conversation while creating it.
- Links are symmetric and not transitive. Merging conversations keeps their links; deleting a conversation permanently removes them.

## Permissions

Agents can link, unlink and create linked conversations only when they can view both conversations. Linked conversations an agent cannot open are counted in the sidebar but never shown.

## API

With FreeScout's [API & Webhooks](https://freescout.net/module/api-webhooks/) module active, linked conversations can be managed through the API. The endpoints use the same API keys as the rest of the API (header `X-FreeScout-API-Key`) and conversation ids, not conversation numbers. Without API & Webhooks the module works as before.

**List linked conversations**

```bash
curl https://helpdesk.example.com/api/conversations/123/linked_conversations \
  -H "X-FreeScout-API-Key: $KEY"
```

```json
{
  "_embedded": {
    "linked_conversations": [
      {
        "id": 456,
        "number": 456,
        "subject": "Return tracking",
        "mailboxId": 2,
        "status": "active",
        "state": "published",
        "source": "api",
        "createdAt": "2026-12-03T10:15:00Z",
        "createdByUserId": 1
      }
    ]
  }
}
```

`source` tells how the link came about: `manual` (linked in FreeScout), `created` (new linked conversation), `forward`, `import` (forward made before installation) or `api`. Drafts are left out.

**Link two conversations**

```bash
curl -X POST https://helpdesk.example.com/api/conversations/123/linked_conversations \
  -H "X-FreeScout-API-Key: $KEY" -H "Content-Type: application/json" \
  -d '{"conversationId": 456}'
```

Answers `201` with the linked conversation in the format above, or `200` if the two were already linked.

**Unlink**

```bash
curl -X DELETE https://helpdesk.example.com/api/conversations/123/linked_conversations/456 \
  -H "X-FreeScout-API-Key: $KEY"
```

Answers `204`, also when the two were not linked.

**Link while creating a conversation**

Add `linkedConversations` with the ids to API & Webhooks' `POST /api/conversations`:

```json
{
  "type": "email",
  "mailboxId": 2,
  "subject": "Wrong item shipped",
  "customer": {"email": "fulfiller@example.com"},
  "threads": [{"type": "message", "text": "Hello", "user": 1}],
  "linkedConversations": [123]
}
```

All ids are checked first: if one cannot be linked, the request fails with `400` and no conversation is created. The timelines show "created this conversation from" and "created linked conversation", as for a new linked conversation made in FreeScout.

**Errors and permissions**

- `404` when the conversation in the URL does not exist, `403` when a personal API key may not open it.
- `400` for an id in the request body that does not exist or cannot be opened ("Conversation 456 not found"), for a draft, for linking a conversation with itself and for an invalid body. Errors come in API & Webhooks' format, with the message in `_embedded.errors[0].message`.
- The global API key reaches every conversation. A personal API key reaches the conversations its owner can view, within the key's mailbox restriction; read-only keys can only list.
- Timeline entries name the owner of a personal key. With the global key they read "Linked with #456 via the API" and similar.

## Installation

1. Download `LinkedConversations.zip` from the [latest release](https://github.com/automaze-me/freescout-linked-conversations/releases/latest).
2. Extract it into FreeScout's `Modules/` directory (you get `Modules/LinkedConversations/`).
3. Activate **Linked Conversations** under Manage → Modules.

Requires FreeScout 1.8.160 or newer. Updates are offered on the Modules page.

If your installation keeps `Modules/` outside the FreeScout directory (a symlink, common in Docker images), run **Manage → Tools → Migrate DB** after activating or updating, because FreeScout may skip module migrations there.

## Uninstalling

Deactivating keeps the `conversation_links` table, so re-activating restores all links. While the module is inactive, its timeline entries show as empty grey lines. Deleting the module (not just deactivating it) also leaves the `conversation_links` table and the module's timeline entries (shown as empty grey lines) in place; the table can be dropped manually if no longer needed.

## Development

Tests run against FreeScout's `testing` database connection, with the module active there:

```bash
vendor/bin/phpunit -c Modules/LinkedConversations/phpunit.xml
```

## License

MIT, see [LICENSE](LICENSE).
