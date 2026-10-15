<?php
declare(strict_types=1);
require "/var/www/app/bootstrap.php";
function expect(bool $value, string $message): void
{
    if (!$value) {
        throw new RuntimeException($message);
    }
}
$config = namyu_db_config();
$root = new PDO(
    "mysql:host=" . $config["host"] . ";port=" . $config["port"] . ";charset=utf8mb4",
    "root",
    getenv("NAMYU_REVIEW_ROOT_PASSWORD"),
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION],
);
$name = "namyu_session_" . bin2hex(random_bytes(6));
$created = false;
try {
    expect(preg_match('/^namyu_session_[a-f0-9]{12}$/', $name) === 1, "Invalid temporary DB");
    $root->exec("CREATE DATABASE `" . $name . "` CHARACTER SET utf8mb4");
    $created = true;
    putenv("NAMYU_DB_NAME=" . $name);
    putenv("NAMYU_DB_USER=root");
    putenv("NAMYU_DB_PASSWORD=" . getenv("NAMYU_REVIEW_ROOT_PASSWORD"));
    namyu_migrate();
    $db = namyu_db();
    $userInsert = $db->prepare(
        "INSERT INTO users(username,email,display_name,password_hash,role) VALUES (?,?,?,?,?)",
    );
    $ids = [];
    foreach (
        [
            ["owner", "owner@example.test", "Owner", "owner"],
            ["member", "member@example.test", "Member", "member"],
            ["other", "other@example.test", "Other", "member"],
        ]
        as $u
    ) {
        $userInsert->execute([
            $u[0],
            $u[1],
            $u[2],
            password_hash("review-password", PASSWORD_DEFAULT),
            $u[3],
        ]);
        $ids[] = (int) $db->lastInsertId();
    }
    [$owner, $member, $other] = $ids;
    $_SESSION = ["user_id" => $owner];
    $document = namyu_validate_page_document(
        [
            "mode" => "grid",
            "grid" => ["columns" => 99, "gap" => 16],
            "tokens" => [
                "accent" => ["label" => "Accent", "style" => ["color" => "#abcdef", "textAlign" => "center"]],
            ],
            "blocks" => [
                [
                    "id" => "public",
                    "type" => "text",
                    "content" => "Public",
                    "token" => "accent",
                    "style" => ["textAlign" => "right"],
                ],
                ["id" => "admin", "type" => "text", "content" => "Secret", "visibility" => "admin"],
                ["id" => "hidden", "type" => "text", "content" => "Hidden", "visibility" => "hidden"],
                ["id" => "member", "type" => "text", "content" => "Member", "visibility" => "member"],
                ["id" => "guest", "type" => "text", "content" => "Guest", "visibility" => "guest"],
                ["id" => "owner", "type" => "text", "content" => "Owner", "visibility" => "owner"],
            ],
        ],
        "guide",
    );
    expect(
        $document !== null && $document["mode"] === "grid" && $document["grid"]["columns"] === 12,
        "Grid validation failed",
    );
    expect($document["blocks"][0]["style"]["textAlign"] === "right", "Text alignment dropped");
    expect(count(namyu_visible_blocks($document)) === 4, "Owner visibility failed");
    $_SESSION = ["user_id" => $member];
    $visible = namyu_visible_blocks($document);
    expect(array_column($visible, "id") === ["public", "member"], "Member sees restricted block");
    expect(
        $visible[0]["style"]["color"] === "#abcdef" && $visible[0]["style"]["textAlign"] === "center",
        "Style token not applied",
    );
    $_SESSION = [];
    expect(
        array_column(namyu_visible_blocks($document), "id") === ["public", "guest"],
        "Guest visibility failed",
    );
    $_SESSION = ["user_id" => $owner];
    $before = namyu_page_document("guide");
    $revision = namyu_draft_revision("guide");
    $next = namyu_save_draft("guide", $document, $revision);
    expect($next !== null, "Draft save failed");
    expect(namyu_page_document("guide") === $before, "Draft changed public document");
    expect(namyu_save_draft("guide", $document, $revision) === null, "Stale draft overwrote changes");
    expect(namyu_save_page_document("guide", $document), "Publishing failed");
    expect(namyu_page_document("guide")["mode"] === "grid", "Published grid lost");
    $empty = namyu_validate_page_document(["blocks" => []], "guide");
    expect(namyu_save_page_document("guide", $empty), "Empty document failed");
    expect(namyu_page_document("guide")["blocks"] === [], "Deleted blocks reappeared");
    $copy = namyu_copy_template("board-list", "Copied board");
    expect($copy !== null && isset(namyu_editable_pages()[$copy]), "Template copy missing");
    expect(
        namyu_apply_menu_template("copied-menu", "Copied", $copy) !== null,
        "Copied template not applicable",
    );
    expect(namyu_delete_saved_template($copy), "Template deletion failed");
    expect(
        namyu_menu_templates()["copied-menu"]["sourceTemplateKey"] === "board-list",
        "Deletion broke applied feature",
    );
    $markup = namyu_markdown(
        "# Heading\n\n**Bold** [safe](/home) [bad](javascript:alert)\n<script>alert(1)</script>\n\n```\n<img onerror=alert(1)>\n```\n\n- Item",
    );
    expect(
        str_contains($markup, "<h1>Heading</h1>") &&
            str_contains($markup, "<strong>Bold</strong>") &&
            str_contains($markup, "<li>Item</li>"),
        "Markdown formatting failed",
    );
    expect(
        !str_contains($markup, "<script>") &&
            !str_contains($markup, 'href="javascript:') &&
            !str_contains($markup, "<img"),
        "Markdown XSS",
    );
    $site = namyu_site_config();
    $site["characters"] = [
        "growthEnabled" => true,
        "fields" => [],
        "stats" => [["key" => "hp", "label" => "HP", "min" => 0, "max" => 100]],
    ];
    expect(namyu_save_site_config($site), "Site fixture failed");
    $character = namyu_save_character(
        [
            "name" => "First",
            "profile" => "Before",
            "growthStage" => "Young",
            "status" => "approved",
            "stats" => ["hp" => 42],
        ],
        null,
        true,
    );
    $target = namyu_save_character(
        ["name" => "Second", "profile" => "Other", "status" => "approved"],
        null,
        true,
    );
    expect($character !== null && $target !== null, "Character creation failed");
    expect(
        namyu_save_character(
            [
                "name" => "First",
                "profile" => "After",
                "growthStage" => "Adult",
                "status" => "approved",
                "stats" => ["hp" => 50],
            ],
            $character,
            true,
        ) === $character,
        "Growth update failed",
    );
    $history = namyu_character_history($character);
    expect(count($history) === 1 && $history[0]["stage"] === "Young", "Growth history lost");
    expect(namyu_save_relation($character, $target, "Friend", "Description"), "Relationship save failed");
    $_SESSION = ["user_id" => $other];
    expect(!namyu_save_relation($character, $target, "Injected", ""), "Non-owner relation write accepted");
    $_SESSION = ["user_id" => $owner];
    $room = namyu_create_chat_room(
        ["title" => "Direct", "roomType" => "direct", "memberIds" => $member],
        $owner,
    );
    expect($room !== null, "Direct chat fixture failed");
    $message = namyu_send_chat_message($room, $owner, "Hello");
    expect($message !== null, "Chat send failed");
    $countNotifications = $db->prepare("SELECT COUNT(*) FROM notifications WHERE user_id=?");
    $countNotifications->execute([$member]);
    expect((int) $countNotifications->fetchColumn() === 1, "Notification missing");
    $memberRooms = namyu_chat_rooms($member);
    expect((int) $memberRooms[0]["unreadCount"] === 1, "Unread count wrong");
    namyu_mark_chat_read($room, $member, $message);
    expect((int) namyu_chat_rooms($member)[0]["unreadCount"] === 0, "Read cursor failed");
    $db->prepare("INSERT INTO user_blocks(user_id,blocked_id) VALUES (?,?)")->execute([$member, $owner]);
    expect(namyu_send_chat_message($room, $owner, "Blocked") === null, "Blocked direct send accepted");
    $_SESSION = ["user_id" => $member];
    expect(namyu_chat_messages($room) === [], "Blocked messages visible");
    $_SESSION = ["user_id" => $owner];
    $token = namyu_issue_password_reset($member);
    expect(!namyu_complete_password_reset($token, "short"), "Weak reset password accepted");
    expect(namyu_complete_password_reset($token, "changed-review-password"), "Valid password reset failed");
    expect(!namyu_complete_password_reset($token, "another-review-password"), "Reset token reused");
    $backup = namyu_create_backup();
    expect(namyu_validate_backup($backup), "Current backup rejected");
    foreach (
        [
            "character_field_values",
            "spot_messages",
            "page_drafts",
            "post_attachments",
            "character_revisions",
            "notifications",
        ]
        as $table
    ) {
        expect(array_key_exists($table, $backup["tables"]), "Backup missing " . $table);
    }
    $bad = $backup;
    unset($bad["tables"]["character_field_values"]);
    expect(!namyu_restore_backup($bad), "Incomplete backup destroyed data");
    $bad = $backup;
    $bad["tables"]["users"][0]["unsafe`column"] = 1;
    expect(!namyu_validate_backup($bad), "Unsafe backup column accepted");
    $db->exec('UPDATE character_field_values SET value_text="99"');
    expect(namyu_restore_backup($backup), "Backup restore failed");
    expect(namyu_character_field_values($character)["hp"] === "50", "Stats not restored");
    expect(count(namyu_character_history($character)) === 1, "History not restored");
    $board = namyu_board_by_slug("notice");
    $post = namyu_save_board_post((int) $board["id"], [
        "title" => "Private file",
        "content" => "Body",
        "postPassword" => "secret",
    ]);
    $attachment = ["post_id" => $post, "board_id" => $board["id"]];
    $_SESSION = ["user_id" => $member];
    expect(!namyu_attachment_access($attachment), "Password-protected download accessible");
    $_SESSION["board_unlocked"][$post] = true;
    expect(namyu_attachment_access($attachment), "Unlocked attachment rejected");
    $_SESSION = ["user_id" => $owner];
    namyu_cleanup_history(90);
    echo "Session integration tests passed: role visibility, grid, tokens, drafts/conflicts, publishing, template copy/delete, Markdown XSS, character history/relations, chat/read/block/notifications, password reset, backup roundtrip, download permissions, retention\n";
} finally {
    if ($created) {
        $root->exec("DROP DATABASE `" . $name . "`");
    }
}
