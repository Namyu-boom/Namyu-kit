<?php
declare(strict_types=1);

function namyu_migrate_economy(): void
{
    $db = namyu_db();
    if (
        $db
            ->query(
                "SELECT 1 FROM schema_migrations WHERE version='2026-10-15-character-economy'",
            )
            ->fetchColumn()
    ) {
        return;
    }
    $columns = $db
        ->query("SHOW COLUMNS FROM economy_items")
        ->fetchAll(PDO::FETCH_COLUMN);
    foreach (
        [
            "sell_price" => "INT UNSIGNED NOT NULL DEFAULT 0",
            "shop_enabled" => "TINYINT NOT NULL DEFAULT 1",
            "can_sell" => "TINYINT NOT NULL DEFAULT 0",
            "can_gift" => "TINYINT NOT NULL DEFAULT 1",
        ]
        as $column => $definition
    ) {
        if (!in_array($column, $columns, true)) {
            $db->exec(
                "ALTER TABLE economy_items ADD COLUMN " .
                    $column .
                    " " .
                    $definition,
            );
        }
    }
    $db->exec(
        "CREATE TABLE IF NOT EXISTS character_inventory (character_id BIGINT UNSIGNED NOT NULL,item_id BIGINT UNSIGNED NOT NULL,quantity INT UNSIGNED NOT NULL DEFAULT 0,PRIMARY KEY(character_id,item_id),FOREIGN KEY(character_id) REFERENCES characters(id) ON DELETE CASCADE,FOREIGN KEY(item_id) REFERENCES economy_items(id) ON DELETE RESTRICT) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
    );
    $db->exec(
        "CREATE TABLE IF NOT EXISTS economy_logs (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,user_id BIGINT UNSIGNED NOT NULL,character_id BIGINT UNSIGNED NULL,target_character_id BIGINT UNSIGNED NULL,item_id BIGINT UNSIGNED NULL,quantity INT NOT NULL DEFAULT 0,amount BIGINT NOT NULL DEFAULT 0,action VARCHAR(30) NOT NULL,details_json TEXT NOT NULL,request_key VARCHAR(64) NULL,created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,UNIQUE KEY request_once(user_id,request_key),INDEX(user_id,id),FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE CASCADE) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
    );
    $db->exec(
        "INSERT IGNORE INTO schema_migrations(version) VALUES ('2026-10-15-character-economy')",
    );
}

function namyu_owned_characters(int $user): array
{
    $stmt = namyu_db()->prepare(
        'SELECT id,name FROM characters WHERE owner_id=? AND status="approved" ORDER BY name,id',
    );
    $stmt->execute([$user]);
    return $stmt->fetchAll();
}

function namyu_migrate_primary_character(): void
{
    $db = namyu_db();
    if ($db->query("SELECT 1 FROM schema_migrations WHERE version='2026-10-26-primary-character'")->fetchColumn()) {
        return;
    }
    $columns = $db->query("SHOW COLUMNS FROM users")->fetchAll(PDO::FETCH_COLUMN);
    if (!in_array("primary_character_id", $columns, true)) {
        $db->exec("ALTER TABLE users ADD COLUMN primary_character_id BIGINT UNSIGNED NULL");
    }
    $db->exec("INSERT IGNORE INTO schema_migrations(version) VALUES ('2026-10-26-primary-character')");
}

// 대표 캐릭터. 지정하지 않았거나 지정한 캐릭터가 승인 상태가 아니면 가장 먼저 만든 승인 캐릭터.
function namyu_primary_character(int $user): ?int
{
    $stmt = namyu_db()->prepare(
        'SELECT c.id FROM characters c JOIN users u ON u.id=c.owner_id WHERE c.owner_id=? AND c.status="approved" ORDER BY c.id<=>u.primary_character_id DESC,c.id LIMIT 1',
    );
    $stmt->execute([$user]);
    $character = (int) $stmt->fetchColumn();
    return $character > 0 ? $character : null;
}

function namyu_set_primary_character(int $user, int $character): void
{
    $stmt = namyu_db()->prepare('SELECT 1 FROM characters WHERE id=? AND owner_id=? AND status="approved"');
    $stmt->execute([$character, $user]);
    if (!$stmt->fetchColumn()) {
        throw new RuntimeException("소유한 승인 캐릭터만 대표로 지정할 수 있습니다.");
    }
    namyu_db()->prepare("UPDATE users SET primary_character_id=? WHERE id=?")->execute([$character, $user]);
}

// 행동하는 캐릭터는 항상 대표 캐릭터. 폼이 character_id를 보내면 소유 여부만 확인한다.
function namyu_inventory_character(int $user): ?int
{
    if (isset($_POST["character_id"]) && (int) $_POST["character_id"] > 0) {
        $selected = (int) $_POST["character_id"];
        foreach (namyu_owned_characters($user) as $character) {
            if ((int) $character["id"] === $selected) {
                return $selected;
            }
        }
        throw new RuntimeException("소유한 승인 캐릭터를 선택해 주세요.");
    }
    return namyu_primary_character($user);
}

function namyu_character_add_inventory(
    int $character,
    int $item,
    int $quantity,
): void {
    namyu_db()
        ->prepare(
            "INSERT INTO character_inventory(character_id,item_id,quantity) VALUES (?,?,?) ON DUPLICATE KEY UPDATE quantity=GREATEST(0,quantity+VALUES(quantity))",
        )
        ->execute([$character, $item, $quantity]);
}

function namyu_render_inventory_selector(int $user): void
{
    $selected = namyu_primary_character($user);
    if ($selected === null) {
        echo "<p>승인된 캐릭터가 필요합니다. 기존 보유품은 캐릭터를 만든 후 이전할 수 있습니다.</p>";
        return;
    }
    $characters = namyu_owned_characters($user);
    if (count($characters) === 1) {
        echo '<p class="inventory-selector">대표 캐릭터 <strong>' . namyu_escape($characters[0]["name"]) . "</strong></p>";
        return;
    }
    echo '<form method="post" action="/characters/primary" class="inventory-selector board-search-form">';
    echo '<input type="hidden" name="csrf_token" value="' . namyu_escape(namyu_csrf_token()) . '">';
    echo '<input type="hidden" name="return" value="' . namyu_escape((string) ($_SERVER["REQUEST_URI"] ?? "/home")) . '">';
    echo '<label>대표 캐릭터 <select name="character_id">';
    foreach ($characters as $character) {
        echo '<option value="' .
            (int) $character["id"] .
            '"' .
            ((int) $character["id"] === $selected ? " selected" : "") .
            ">" .
            namyu_escape($character["name"]) .
            "</option>";
    }
    echo "</select></label>";
    echo "<button>대표 캐릭터 변경</button></form>";
}

function namyu_economy_log(
    int $user,
    ?int $character,
    string $action,
    int $item = 0,
    int $quantity = 0,
    int $amount = 0,
    array $details = [],
    ?int $target = null,
    ?string $request = null,
): void {
    namyu_db()
        ->prepare(
            "INSERT INTO economy_logs(user_id,character_id,target_character_id,item_id,quantity,amount,action,details_json,request_key) VALUES (?,?,?,?,?,?,?,?,?)",
        )
        ->execute([
            $user,
            $character,
            $target,
            $item ?: null,
            $quantity,
            $amount,
            $action,
            json_encode($details, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
            $request,
        ]);
}

function namyu_character_search(string $query, int $excludeUser = 0): array
{
    $query = mb_substr(trim($query), 0, 80);
    if ($query === "") {
        return [];
    }
    $stmt = namyu_db()->prepare(
        'SELECT c.id,c.name,c.image_path AS imagePath FROM characters c JOIN users u ON u.id=c.owner_id WHERE c.status="approved" AND u.active=1 AND c.owner_id<>? AND LOCATE(?,c.name)>0 ORDER BY c.name,c.id LIMIT 30',
    );
    $stmt->execute([$excludeUser, $query]);
    return $stmt->fetchAll();
}

function namyu_inventory_transfer(
    int $user,
    string $action,
    int $item,
    int $quantity,
    int $target,
    string $request,
): void {
    if (
        !in_array($action, ["gift", "sell", "migrate"], true) ||
        $quantity < 1 ||
        $quantity > 999 ||
        !preg_match('/^[a-f0-9]{32}$/D', $request)
    ) {
        throw new RuntimeException("수량과 요청을 확인해 주세요.");
    }
    $character = namyu_inventory_character($user);
    if (!$character) {
        throw new RuntimeException("승인된 캐릭터가 필요합니다.");
    }
    $db = namyu_db();
    $db->beginTransaction();
    try {
        // All inventory writers lock users first; gifts lock both owners in numeric order.
        $owners = [$user];
        if ($action === "gift") {
            $stmt = $db->prepare(
                'SELECT owner_id FROM characters WHERE id=? AND status="approved"',
            );
            $stmt->execute([$target]);
            $recipient = (int) $stmt->fetchColumn();
            if (!$recipient || $target === $character) {
                throw new RuntimeException("받을 캐릭터를 확인해 주세요.");
            }
            $owners[] = $recipient;
        }
        sort($owners, SORT_NUMERIC);
        foreach (array_unique($owners) as $owner) {
            $stmt = $db->prepare(
                "SELECT id FROM users WHERE id=? AND active=1 FOR UPDATE",
            );
            $stmt->execute([$owner]);
            if (!$stmt->fetchColumn()) {
                throw new RuntimeException("사용할 수 없는 회원입니다.");
            }
        }
        $stmt = $db->prepare(
            'SELECT id FROM characters WHERE id=? AND owner_id=? AND status="approved" FOR UPDATE',
        );
        $stmt->execute([$character, $user]);
        if (!$stmt->fetchColumn()) {
            throw new RuntimeException("캐릭터 소유권을 확인해 주세요.");
        }
        $stmt = $db->prepare(
            "SELECT id FROM economy_logs WHERE user_id=? AND request_key=?",
        );
        $stmt->execute([$user, $request]);
        if ($stmt->fetchColumn()) {
            throw new RuntimeException("이미 처리된 요청입니다.");
        }
        if ($action === "migrate") {
            $stmt = $db->prepare(
                "SELECT item_id,quantity FROM user_inventory WHERE user_id=? AND quantity>0 FOR UPDATE",
            );
            $stmt->execute([$user]);
            $legacy = $stmt->fetchAll();
            if (!$legacy) {
                throw new RuntimeException("이전할 보유품이 없습니다.");
            }
            foreach ($legacy as $row) {
                $reserved = $db->prepare(
                    "SELECT rf.character_id,COUNT(*) AS quantity FROM room_furniture rf JOIN characters c ON c.id=rf.character_id WHERE c.owner_id=? AND rf.item_id=? GROUP BY rf.character_id",
                );
                $reserved->execute([$user, $row["item_id"]]);
                $remaining = (int) $row["quantity"];
                foreach ($reserved->fetchAll() as $placed) {
                    $amount = min($remaining, (int) $placed["quantity"]);
                    if ($amount > 0) {
                        namyu_character_add_inventory(
                            (int) $placed["character_id"],
                            (int) $row["item_id"],
                            $amount,
                        );
                    }
                    $remaining -= $amount;
                }
                if ($remaining > 0) {
                    namyu_character_add_inventory(
                        $character,
                        (int) $row["item_id"],
                        $remaining,
                    );
                }
            }
            $db->prepare("DELETE FROM user_inventory WHERE user_id=?")->execute(
                [$user],
            );
            namyu_economy_log(
                $user,
                $character,
                "migrate",
                0,
                0,
                0,
                ["items" => $legacy],
                null,
                $request,
            );
        } else {
            $stmt = $db->prepare(
                'SELECT * FROM economy_items WHERE id=? AND status="published" FOR UPDATE',
            );
            $stmt->execute([$item]);
            $record = $stmt->fetch();
            if (
                !$record ||
                !(
                    $record[$action === "sell" ? "can_sell" : "can_gift"] ??
                    false
                )
            ) {
                throw new RuntimeException(
                    "이 아이템은 판매 또는 선물할 수 없습니다.",
                );
            }
            $reserved = $db->prepare(
                "SELECT COUNT(*) FROM room_furniture WHERE character_id=? AND item_id=?",
            );
            $reserved->execute([$character, $item]);
            $placed = (int) $reserved->fetchColumn();
            $stmt = $db->prepare(
                "UPDATE character_inventory SET quantity=quantity-? WHERE character_id=? AND item_id=? AND quantity>=?",
            );
            $stmt->execute([$quantity, $character, $item, $quantity + $placed]);
            if ($stmt->rowCount() !== 1) {
                throw new RuntimeException(
                    "수량이 부족하거나 방에 배치된 물품입니다.",
                );
            }
            $amount = 0;
            if ($action === "sell") {
                $amount = (int) $record["sell_price"] * $quantity;
                namyu_credit_wallet($user, $amount);
            } else {
                $stmt = $db->prepare(
                    'SELECT id FROM characters WHERE id=? AND owner_id=? AND status="approved" FOR UPDATE',
                );
                $stmt->execute([$target, $recipient]);
                if (!$stmt->fetchColumn()) {
                    throw new RuntimeException("받을 캐릭터가 변경되었습니다.");
                }
                if (namyu_user_blocked($user, $recipient)) {
                    throw new RuntimeException(
                        "선물을 보낼 수 없는 대상입니다.",
                    );
                }
                namyu_character_add_inventory($target, $item, $quantity);
                namyu_notify(
                    $recipient,
                    "캐릭터에게 선물이 도착했습니다.",
                    "/inventory?character_id=" . $target,
                );
            }
            namyu_economy_log(
                $user,
                $character,
                $action,
                $item,
                $quantity,
                $amount,
                ["name" => $record["name"]],
                $action === "gift" ? $target : null,
                $request,
            );
        }
        $db->commit();
    } catch (Throwable $error) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        throw $error;
    }
}
