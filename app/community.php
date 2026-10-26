<?php
declare(strict_types=1);
function namyu_common_elements_enabled(array $site, ?string $pageKey = null, ?string $path = null): bool
{
    if (($site["header"]["commonEnabled"] ?? true) !== true) {
        return false;
    }
    $path = rtrim($path ?? (parse_url($_SERVER["REQUEST_URI"] ?? "/", PHP_URL_PATH) ?: "/"), "/") ?: "/";
    if (in_array($path, $site["header"]["hiddenCommonRoutes"] ?? [], true)) {
        return false;
    }
    if ($pageKey !== null && $pageKey !== "common-header") {
        if ((namyu_page_document($pageKey)["canvas"]["hideCommon"] ?? false) === true) {
            return false;
        }
    }
    return true;
}
function namyu_public_page_key_for_path(string $path, array $site): ?string
{
    $menuKey = namyu_menu_template_for_path($path, $site);
    if ($menuKey !== null) {
        return $menuKey;
    }
    $pages = [
        "/" => "intro",
        "/home" => "home",
        "/guide" => "guide",
        "/characters" => "character-list",
        "/world" => "world-list",
        "/explore" => "explore-list",
        "/fishing" => "fishing-list",
        "/inventory" => "inventory",
        "/shop" => "shop",
        "/chat" => "chat-list",
        "/mypage" => "mypage",
        "/login" => "login",
        "/register" => "register",
    ];
    if (isset($pages[$path])) {
        return $pages[$path];
    }
    if (str_starts_with($path, "/board/")) {
        return "board-list";
    }
    foreach (namyu_custom_pages() as $page) {
        if ($path === "/p/" . $page["slug"]) {
            return $page["pageKey"];
        }
    }
    return null;
}
function namyu_image_dimensions(string $source): ?array
{
    if (preg_match('#^/media\?file=([a-f0-9]{32}\.(?:png|jpe?g|webp|gif))$#', $source, $match) !== 1) {
        return null;
    }
    $path = namyu_data_path("uploads/" . $match[1]);
    $size = is_file($path) ? @getimagesize($path) : false;
    return $size && $size[0] > 0 && $size[1] > 0 ? ["width" => $size[0], "height" => $size[1]] : null;
}
function namyu_migrate_community(): void
{
    $db = namyu_db();
    if (
        !$db
            ->query('SELECT 1 FROM schema_migrations WHERE version="2026-10-14-character-fields"')
            ->fetchColumn()
    ) {
        $db->exec(
            "CREATE TABLE IF NOT EXISTS character_field_values (character_id BIGINT UNSIGNED NOT NULL,field_key VARCHAR(40) NOT NULL,value_text TEXT NOT NULL,PRIMARY KEY(character_id,field_key),CONSTRAINT fk_character_field_owner FOREIGN KEY(character_id) REFERENCES characters(id) ON DELETE CASCADE) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        );
        $db->prepare("INSERT IGNORE INTO schema_migrations (version) VALUES (?)")->execute([
            "2026-10-14-character-fields",
        ]);
    }
    if ($db->query('SELECT 1 FROM schema_migrations WHERE version="2026-10-14-community"')->fetchColumn()) {
        return;
    }
    $db->exec(
        'CREATE TABLE IF NOT EXISTS item_categories (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,name VARCHAR(80) NOT NULL UNIQUE,kind ENUM("general","furniture") NOT NULL DEFAULT "general",sort_order INT NOT NULL DEFAULT 0) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4',
    );
    if (!$db->query("SHOW COLUMNS FROM economy_items LIKE 'category_id'")->fetch()) {
        $db->exec(
            "ALTER TABLE economy_items ADD COLUMN category_id BIGINT UNSIGNED NULL, ADD CONSTRAINT fk_item_category FOREIGN KEY (category_id) REFERENCES item_categories(id) ON DELETE RESTRICT",
        );
    }
    $insert = $db->prepare("INSERT IGNORE INTO item_categories (name,kind,sort_order) VALUES (?,?,?)");
    foreach (
        [
            ["기타", "general", 90],
            ["가구", "furniture", 10],
            ["소모품", "general", 20],
            ["장비", "general", 30],
            ["재료", "general", 40],
        ]
        as $row
    ) {
        $insert->execute($row);
    }
    foreach (
        $db
            ->query("SELECT DISTINCT type FROM economy_items WHERE category_id IS NULL")
            ->fetchAll(PDO::FETCH_COLUMN)
        as $type
    ) {
        $label = match ($type) {
            "furniture", "가구" => "가구",
            "etc", "" => "기타",
            default => $type,
        };
        $insert->execute([$label, $label === "가구" ? "furniture" : "general", 50]);
        $stmt = $db->prepare(
            "UPDATE economy_items SET category_id=(SELECT id FROM item_categories WHERE name=?) WHERE type=? AND category_id IS NULL",
        );
        $stmt->execute([$label, $type]);
    }
    $db->exec(
        'CREATE TABLE IF NOT EXISTS character_rooms (character_id BIGINT UNSIGNED PRIMARY KEY,name VARCHAR(100) NOT NULL,enabled TINYINT NOT NULL DEFAULT 1,background VARCHAR(7) NOT NULL DEFAULT "#f0e9f5",CONSTRAINT fk_room_character FOREIGN KEY (character_id) REFERENCES characters(id) ON DELETE CASCADE) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4',
    );
    $db->exec(
        "CREATE TABLE IF NOT EXISTS room_furniture (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,character_id BIGINT UNSIGNED NOT NULL,item_id BIGINT UNSIGNED NOT NULL,x SMALLINT UNSIGNED NOT NULL DEFAULT 50,y SMALLINT UNSIGNED NOT NULL DEFAULT 50,CONSTRAINT fk_furniture_room FOREIGN KEY (character_id) REFERENCES character_rooms(character_id) ON DELETE CASCADE,CONSTRAINT fk_furniture_item FOREIGN KEY (item_id) REFERENCES economy_items(id) ON DELETE RESTRICT,INDEX room_items(character_id,item_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
    );
    $db->prepare("INSERT IGNORE INTO schema_migrations (version) VALUES (?)")->execute([
        "2026-10-14-community",
    ]);
}
function namyu_entity_slug(string $table, ?int $id = null): string
{
    if (!in_array($table, ["boards", "world_documents", "explore_regions", "fishing_spots"], true)) {
        throw new InvalidArgumentException("Unknown entity");
    }
    if ($id) {
        $stmt = namyu_db()->prepare("SELECT slug FROM " . $table . " WHERE id=?");
        $stmt->execute([$id]);
        $slug = $stmt->fetchColumn();
        return $slug === false ? "" : (string) $slug;
    }
    return "entry-" . bin2hex(random_bytes(10));
}
function namyu_notice_feed(int $limit = 5): array
{
    $rows = [];
    $board = namyu_board_by_slug("notice");
    if ($board && namyu_can_read_board($board)) {
        foreach (namyu_public_board_posts((int) $board["id"], 100) as $row) {
            $row["href"] = "/board/notice?id=" . $row["id"];
            $rows[] = $row;
        }
    }
    foreach (namyu_notices() as $row) {
        $row["href"] = "/board/notice?legacy=" . $row["id"];
        $row["authorName"] = "운영";
        $rows[] = $row;
    }
    usort(
        $rows,
        static fn(array $a, array $b): int => strcmp(
            (string) ($b["createdAt"] ?? ""),
            (string) ($a["createdAt"] ?? ""),
        ),
    );
    return array_slice($rows, 0, $limit);
}
function namyu_item_categories(): array
{
    return namyu_db()
        ->query("SELECT id,name,kind,sort_order AS sortOrder FROM item_categories ORDER BY sort_order,name")
        ->fetchAll();
}
function namyu_update_character_record(
    int $id,
    array $values,
    ?int $ownerId,
    bool $admin,
    array $fields = [],
): ?int {
    $db = namyu_db();
    $db->beginTransaction();
    try {
        $stmt = $db->prepare("SELECT owner_id FROM characters WHERE id=? FOR UPDATE");
        $stmt->execute([$id]);
        $oldOwner = $stmt->fetchColumn();
        if ($oldOwner === false || (!$admin && (int) $oldOwner !== (int) (namyu_current_user()["id"] ?? 0))) {
            $db->rollBack();
            return null;
        }
        if (!$admin && namyu_character($id, true)['status'] !== 'pending') {
            $db->rollBack();
            return null;
        }
        if ((int) $oldOwner !== (int) $ownerId) {
            $db->prepare("DELETE FROM room_furniture WHERE character_id=?")->execute([$id]);
        }
        if (namyu_growth_enabled()) {
            $previous = namyu_character($id, true);
            $snapshot = ["character" => $previous, "fields" => namyu_character_field_values($id)];
            $db->prepare(
                "INSERT INTO character_revisions(character_id,stage,document_json) VALUES (?,?,?)",
            )->execute([
                $id,
                (string) ($previous["growthStage"] ?? ""),
                json_encode($snapshot, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
            ]);
        }
        $stmt = $db->prepare(
            "UPDATE characters SET name=?,summary=?,profile=?,image_path=?,growth_stage=?,status=?,owner_id=? WHERE id=?",
        );
        $stmt->execute([...$values, $ownerId, $id]);
        namyu_store_character_fields($id, $fields);
        $db->commit();
        return $id;
    } catch (Throwable) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        return null;
    }
}
function namyu_save_item_record(array $input, ?int $id = null): ?int
{
    $name = mb_substr(trim((string) ($input["name"] ?? "")), 0, 120);
    if ($name === "") {
        return null;
    }
    $existing = $id ? namyu_item($id, true) : null;
    if ($id && !$existing) {
        return null;
    }
    $categoryId = (int) ($input["categoryId"] ?? ($existing["categoryId"] ?? 0));
    $categories = namyu_item_categories();
    $category = null;
    foreach ($categories as $row) {
        if ((int) $row["id"] === $categoryId) {
            $category = $row;
        }
    }
    if (!$category && $categoryId === 0) {
        foreach ($categories as $row) {
            if ($row["name"] === "기타") {
                $category = $row;
                break;
            }
        }
    }
    if (!$category) {
        return null;
    }
    $categoryId = (int) $category["id"];
    if ($id && $category["kind"] !== "furniture") {
        $stmt = namyu_db()->prepare("SELECT COUNT(*) FROM room_furniture WHERE item_id=?");
        $stmt->execute([$id]);
        if ((int) $stmt->fetchColumn() > 0) {
            return null;
        }
    }
    $slug = $existing["slug"] ?? "item-" . bin2hex(random_bytes(10));
    $type = $category["kind"] === "furniture" ? "furniture" : "etc";
    $description = mb_substr(trim((string) ($input["description"] ?? "")), 0, 20000);
    $price = max(0, min(1000000000, (int) ($input["price"] ?? 0)));
    $image = namyu_safe_link($input["imagePath"] ?? ($existing["imagePath"] ?? ""));
    if ($image !== "" && preg_match('#^/media\?file=[a-f0-9]{32}\.(?:png|jpe?g|webp|gif)$#', $image) !== 1) {
        return null;
    }
    $status = in_array($input["status"] ?? "published", ["draft", "published", "hidden"], true)
        ? ($input["status"] ?? "published")
        : "published";
    $sellPrice = max(0, min(1000000000, (int) ($input['sell_price'] ?? $existing['sell_price'] ?? 0)));
    $shopEnabled = (int) (($input['shop_enabled'] ?? $existing['shop_enabled'] ?? 1) === '1' || ($input['shop_enabled'] ?? $existing['shop_enabled'] ?? 1) === 1);
    $canSell = (int) (($input['can_sell'] ?? $existing['can_sell'] ?? 0) == 1);
    $canGift = (int) (($input['can_gift'] ?? $existing['can_gift'] ?? 1) == 1);
    $canUse = (int)(($input['can_use']??$existing['can_use']??0)==1);
    $hpEffect=max(-10000,min(10000,(int)($input['hp_effect']??$existing['hp_effect']??0)));
    $mpEffect=max(-10000,min(10000,(int)($input['mp_effect']??$existing['mp_effect']??0)));
    $statKey = (string) ($input['stat_key'] ?? $existing['stat_key'] ?? '');
    $statEffect = max(0, min(10000, (int) ($input['stat_effect'] ?? $existing['stat_effect'] ?? 0)));
    if ($statKey !== '' && !in_array($statKey, array_column(namyu_character_stats(), 'key'), true)) return null;
    try {
        if ($id) {
            $stmt = namyu_db()->prepare(
                "UPDATE economy_items SET name=?,type=?,description=?,price=?,image_path=?,status=?,category_id=?,sell_price=?,shop_enabled=?,can_sell=?,can_gift=?,can_use=?,hp_effect=?,mp_effect=?,stat_key=?,stat_effect=? WHERE id=?",
            );
            return $stmt->execute([
                $name,
                $type,
                $description,
                $price,
                $image ?: null,
                $status,
                $categoryId,
                $sellPrice, $shopEnabled, $canSell, $canGift,
                $canUse, $hpEffect, $mpEffect, $statKey, $statEffect,
                $id,
            ])
                ? $id
                : null;
        }
        $stmt = namyu_db()->prepare(
            "INSERT INTO economy_items (slug,name,type,description,price,image_path,status,category_id,sell_price,shop_enabled,can_sell,can_gift,can_use,hp_effect,mp_effect,stat_key,stat_effect) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)",
        );
        $stmt->execute([$slug, $name, $type, $description, $price, $image ?: null, $status, $categoryId, $sellPrice, $shopEnabled, $canSell, $canGift, $canUse, $hpEffect, $mpEffect, $statKey, $statEffect]);
        return (int) namyu_db()->lastInsertId();
    } catch (PDOException) {
        return null;
    }
}
function namyu_save_item_category(array $input, ?int $id = null): ?int
{
    $name = mb_substr(trim((string) ($input["name"] ?? "")), 0, 80);
    if ($name === "") {
        return null;
    }
    $kind = ($input["kind"] ?? "") === "furniture" ? "furniture" : "general";
    $order = max(0, min(999, (int) ($input["sortOrder"] ?? 0)));
    try {
        if ($id) {
            $stmt = namyu_db()->prepare(
                "SELECT COUNT(*) FROM room_furniture rf JOIN economy_items i ON i.id=rf.item_id WHERE i.category_id=?",
            );
            $stmt->execute([$id]);
            if ($kind !== "furniture" && (int) $stmt->fetchColumn() > 0) {
                return null;
            }
            $stmt = namyu_db()->prepare("UPDATE item_categories SET name=?,kind=?,sort_order=? WHERE id=?");
            return $stmt->execute([$name, $kind, $order, $id]) ? $id : null;
        }
        $stmt = namyu_db()->prepare("INSERT INTO item_categories (name,kind,sort_order) VALUES (?,?,?)");
        $stmt->execute([$name, $kind, $order]);
        return (int) namyu_db()->lastInsertId();
    } catch (PDOException) {
        return null;
    }
}
function namyu_delete_item_category(int $id): bool
{
    $stmt = namyu_db()->prepare("SELECT COUNT(*) FROM economy_items WHERE category_id=?");
    $stmt->execute([$id]);
    if ((int) $stmt->fetchColumn() > 0) {
        return false;
    }
    $stmt = namyu_db()->prepare("DELETE FROM item_categories WHERE id=?");
    $stmt->execute([$id]);
    return $stmt->rowCount() === 1;
}
function namyu_room(int $characterId): ?array
{
    $stmt = namyu_db()->prepare(
        "SELECT r.*,c.name AS characterName,c.owner_id AS ownerId,c.status FROM character_rooms r JOIN characters c ON c.id=r.character_id WHERE r.character_id=?",
    );
    $stmt->execute([$characterId]);
    return $stmt->fetch() ?: null;
}
function namyu_assign_room(int $characterId, string $name, bool $enabled = true): bool
{
    if (namyu_character($characterId, true) === null) {
        return false;
    }
    $name = mb_substr(trim($name), 0, 100);
    if ($name === "") {
        return false;
    }
    $db = namyu_db();
    $db->beginTransaction();
    try {
        $stmt = $db->prepare(
            "INSERT INTO character_rooms (character_id,name,enabled) VALUES (?,?,?) ON DUPLICATE KEY UPDATE name=VALUES(name),enabled=VALUES(enabled)",
        );
        $stmt->execute([$characterId, $name, (int) $enabled]);
        if (!$enabled) {
            $db->prepare("DELETE FROM room_furniture WHERE character_id=?")->execute([$characterId]);
        }
        $db->commit();
        return true;
    } catch (Throwable) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        return false;
    }
}
function namyu_room_furniture(int $characterId): array
{
    $stmt = namyu_db()->prepare(
        "SELECT rf.id,rf.item_id AS itemId,rf.x,rf.y,i.name,i.image_path AS imagePath FROM room_furniture rf JOIN economy_items i ON i.id=rf.item_id WHERE rf.character_id=? ORDER BY rf.id",
    );
    $stmt->execute([$characterId]);
    return $stmt->fetchAll();
}
function namyu_available_furniture(int $userId, ?int $characterId = null): array
{
    $characterId ??= namyu_inventory_character($userId);
    if ($characterId !== null) {
        $stmt = namyu_db()->prepare('SELECT i.id,i.name,i.image_path AS imagePath,ui.quantity-(SELECT COUNT(*) FROM room_furniture rf WHERE rf.character_id=ui.character_id AND rf.item_id=i.id) AS available FROM character_inventory ui JOIN economy_items i ON i.id=ui.item_id JOIN item_categories ic ON ic.id=i.category_id JOIN characters c ON c.id=ui.character_id WHERE ui.character_id=? AND c.owner_id=? AND ic.kind="furniture" ORDER BY i.name');
        $stmt->execute([$characterId,$userId]);
        return $stmt->fetchAll();
    }
    $stmt = namyu_db()->prepare(
        'SELECT i.id,i.name,i.image_path AS imagePath,ui.quantity-COALESCE((SELECT COUNT(*) FROM room_furniture rf JOIN characters c ON c.id=rf.character_id WHERE c.owner_id=ui.user_id AND rf.item_id=i.id),0) AS available FROM user_inventory ui JOIN economy_items i ON i.id=ui.item_id JOIN item_categories ic ON ic.id=i.category_id WHERE ui.user_id=? AND ic.kind="furniture" ORDER BY i.name',
    );
    $stmt->execute([$userId]);
    return $stmt->fetchAll();
}
function namyu_save_room_layout(int $characterId, int $userId, array $layout): bool
{
    if (count($layout) > 100) {
        return false;
    }
    $db = namyu_db();
    $db->beginTransaction();
    try {
        $lock = $db->prepare("SELECT id FROM users WHERE id=? FOR UPDATE");
        $lock->execute([$userId]);
        $stmt = $db->prepare(
            "SELECT c.owner_id,r.enabled FROM characters c JOIN character_rooms r ON r.character_id=c.id WHERE c.id=? FOR UPDATE",
        );
        $stmt->execute([$characterId]);
        $room = $stmt->fetch();
        if (!$room || (int) $room["owner_id"] !== $userId || !(int) $room["enabled"]) {
            $db->rollBack();
            return false;
        }
        $counts = [];
        foreach ($layout as $row) {
            if (
                !is_array($row) ||
                !isset($row["itemId"], $row["x"], $row["y"]) ||
                !is_numeric($row["x"]) ||
                !is_numeric($row["y"]) ||
                $row["x"] < 0 ||
                $row["x"] > 90 ||
                $row["y"] < 0 ||
                $row["y"] > 90
            ) {
                $db->rollBack();
                return false;
            }
            $id = (int) $row["itemId"];
            $counts[$id] = ($counts[$id] ?? 0) + 1;
        }
        foreach ($counts as $itemId => $count) {
            $characterStock = $db->prepare('SELECT ci.quantity FROM character_inventory ci JOIN economy_items i ON i.id=ci.item_id JOIN item_categories ic ON ic.id=i.category_id WHERE ci.character_id=? AND ci.item_id=? AND ic.kind="furniture" FOR UPDATE');
            $characterStock->execute([$characterId,$itemId]);
            $stock = $characterStock->fetchColumn();
            if ($stock !== false && (int)$stock >= $count) continue;
            // Legacy furniture stays usable until explicitly migrated.
            $stmt = $db->prepare(
                'SELECT ui.quantity-COALESCE((SELECT COUNT(*) FROM room_furniture rf JOIN characters c ON c.id=rf.character_id WHERE c.owner_id=ui.user_id AND rf.item_id=ui.item_id AND rf.character_id<>?),0) AS available FROM user_inventory ui JOIN economy_items i ON i.id=ui.item_id JOIN item_categories ic ON ic.id=i.category_id WHERE ui.user_id=? AND ui.item_id=? AND ic.kind="furniture" FOR UPDATE',
            );
            $stmt->execute([$characterId, $userId, $itemId]);
            $available = $stmt->fetchColumn();
            if ($available === false || (int) $available < $count) {
                $db->rollBack();
                return false;
            }
        }
        $db->prepare("DELETE FROM room_furniture WHERE character_id=?")->execute([$characterId]);
        $insert = $db->prepare("INSERT INTO room_furniture (character_id,item_id,x,y) VALUES (?,?,?,?)");
        foreach ($layout as $row) {
            $insert->execute([
                $characterId,
                (int) $row["itemId"],
                (int) round($row["x"]),
                (int) round($row["y"]),
            ]);
        }
        $db->commit();
        return true;
    } catch (Throwable) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        return false;
    }
}

function namyu_growth_enabled(): bool
{
    return (namyu_site_config()["characters"]["growthEnabled"] ?? false) === true;
}
function namyu_character_fields(): array
{
    return namyu_site_config()["characters"]["fields"] ?? [];
}
function namyu_character_stats(): array
{
    return namyu_site_config()["characters"]["stats"] ?? [];
}
function namyu_character_stat_total(): int
{
    return max(0, (int) (namyu_site_config()["characters"]["statTotal"] ?? 0));
}
function namyu_character_derived_stats(): array
{
    $config = namyu_site_config()["characters"]["derivedStats"] ?? null;
    if (is_array($config)) {
        return $config;
    }
    // Default seed: 체력/마력 (base only until an admin picks a source stat).
    return [
        ['key' => 'hp', 'label' => '체력', 'source' => '', 'mult' => 1, 'base' => 100],
        ['key' => 'mp', 'label' => '마력', 'source' => '', 'mult' => 1, 'base' => 30],
    ];
}
function namyu_compute_derived_stat(array $derived, array $statValues): int
{
    $sourceValue = (float) ($statValues[(string) ($derived["source"] ?? "")] ?? 0);
    return (int) round((int) ($derived["base"] ?? 0) + $sourceValue * (float) ($derived["mult"] ?? 1));
}
function namyu_character_field_values(int $id): array
{
    $stmt = namyu_db()->prepare(
        "SELECT field_key,value_text FROM character_field_values WHERE character_id=?",
    );
    $stmt->execute([$id]);
    return $stmt->fetchAll(PDO::FETCH_KEY_PAIR);
}
function namyu_validate_character_fields(array $input, ?int $id): ?array
{
    $values = [];
    $old = $id ? namyu_character_field_values($id) : [];
    if (array_key_exists('skills_present', $input)) {
        $skills = namyu_validate_character_skills($input['skills'] ?? []);
        if ($skills === null) return null;
        $values['_battle_skills'] = json_encode($skills, JSON_THROW_ON_ERROR);
    }
    foreach (namyu_character_fields() as $field) {
        $key = $field["key"];
        $value = mb_substr(trim((string) ($input["fields"][$key] ?? "")), 0, 10000);
        if ($field["type"] === "image") {
            $value = $old[$key] ?? "";
            $upload = $_FILES["field_" . $key] ?? null;
            if (($upload["error"] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
                $value = namyu_store_uploaded_image($upload);
                if ($value === null) {
                    return null;
                }
            }
        }
        if (($field["required"] ?? false) && $value === "") {
            return null;
        }
        if ($field["type"] === "number" && $value !== "" && !is_numeric($value)) {
            return null;
        }
        $values[$key] = $value;
    }
    $statSum = 0.0;
    foreach (namyu_character_stats() as $stat) {
        $key = (string) ($stat["key"] ?? "");
        if ($key === "") {
            continue;
        }
        $min = (float) ($stat["min"] ?? 0);
        $max = max($min + 1, (float) ($stat["max"] ?? 100));
        $raw = $input["stats"][$key] ?? ($stat['default'] ?? "");
        $value = is_numeric($raw) ? max($min, min($max, (float) $raw)) : $min;
        $values[$key] = (string) $value;
        $statSum += $value;
    }
    $statTotal = namyu_character_stat_total();
    if ($statTotal > 0 && $statSum > $statTotal + (float) ($id ? (namyu_character_field_values($id)['_item_stat_total'] ?? 0) : 0)) {
        return null;
    }
    return $values;
}
function namyu_store_character_fields(int $id, array $values): void
{
    $stmt = namyu_db()->prepare(
        "INSERT INTO character_field_values(character_id,field_key,value_text) VALUES (?,?,?) ON DUPLICATE KEY UPDATE value_text=VALUES(value_text)",
    );
    foreach ($values as $key => $value) {
        $stmt->execute([$id, $key, $value]);
    }
}
