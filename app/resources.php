<?php
declare(strict_types=1);

function namyu_migrate_resources(): void
{
    $db = namyu_db();
    if (!$db->query("SELECT 1 FROM schema_migrations WHERE version='2026-10-26-item-stats'")->fetchColumn()) {
        $columns = $db->query("SHOW COLUMNS FROM economy_items")->fetchAll(PDO::FETCH_COLUMN);
        foreach (["stat_key" => "VARCHAR(100) NOT NULL DEFAULT ''", "stat_effect" => "INT NOT NULL DEFAULT 0"] as $column => $definition) {
            if (!in_array($column, $columns, true)) $db->exec("ALTER TABLE economy_items ADD COLUMN " . $column . " " . $definition);
        }
        $db->exec("INSERT IGNORE INTO schema_migrations(version) VALUES ('2026-10-26-item-stats')");
    }
    if (
        $db
            ->query(
                "SELECT 1 FROM schema_migrations WHERE version='2026-10-15-resources'",
            )
            ->fetchColumn()
    ) {
        return;
    }
    $db->exec(
        "CREATE TABLE IF NOT EXISTS character_resources (character_id BIGINT UNSIGNED PRIMARY KEY,hp INT UNSIGNED NOT NULL,mp INT UNSIGNED NOT NULL,FOREIGN KEY(character_id) REFERENCES characters(id) ON DELETE CASCADE) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
    );
    $columns = $db
        ->query("SHOW COLUMNS FROM economy_items")
        ->fetchAll(PDO::FETCH_COLUMN);
    foreach (
        [
            "can_use" => "TINYINT NOT NULL DEFAULT 0",
            "hp_effect" => "INT NOT NULL DEFAULT 0",
            "mp_effect" => "INT NOT NULL DEFAULT 0",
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
        "INSERT IGNORE INTO schema_migrations(version) VALUES ('2026-10-15-resources')",
    );
}

function namyu_resource_stats(int $character, ?array $config = null): array
{
    $config ??= namyu_adventure_config();
    $values = namyu_battle_stat_values($character);
    $stats = [];
    foreach (
        ["hp" => 100, "mp" => 30, "attack" => 12, "defense" => 0, "agility" => 0]
        as $field => $default
    ) {
        $key =
            $config["stats"][$field] ??
            (in_array($field, ["hp", "mp"], true) ? $field : "");
        $stats[$field] = max(
            in_array($field, ["mp", "defense", "agility"], true) ? 0 : 1,
            min(
                10000,
                (int) ($key !== "" ? $values[$key] ?? $default : $default),
            ),
        );
    }
    return $stats;
}

// 하루 기준은 한국 시간 0시. 캐릭터 자원을 읽을 때마다 지난 날짜만큼 회복한다.
function namyu_game_today(): string
{
    return (new DateTimeImmutable("now", new DateTimeZone("Asia/Seoul")))->format("Y-m-d");
}

function namyu_daily_rules(?array $config = null): array
{
    $daily = ($config ?? namyu_adventure_config())["daily"] ?? [];
    return [
        "staminaMax" => max(1, min(100, (int) ($daily["staminaMax"] ?? 5))),
        "stamina" => max(0, min(100, (int) ($daily["stamina"] ?? 5))),
        "hp" => max(0, min(10000, (int) ($daily["hp"] ?? 50))),
        "mp" => max(0, min(10000, (int) ($daily["mp"] ?? 15))),
    ];
}

// 같은 날 여러 번 호출돼도 한 번만 회복되도록 recovered_on 조건으로 갱신한다.
function namyu_apply_daily_recovery(int $character, array $stats, ?array $config = null): void
{
    $rules = namyu_daily_rules($config);
    $today = namyu_game_today();
    $db = namyu_db();
    $db->prepare(
        "INSERT IGNORE INTO character_resources(character_id,hp,mp,stamina,recovered_on) VALUES (?,?,?,?,?)",
    )->execute([$character, $stats["hp"], $stats["mp"], $rules["staminaMax"], $today]);
    $db->prepare(
        "UPDATE character_resources SET " .
            "hp=LEAST(?,hp+COALESCE(DATEDIFF(?,recovered_on),0)*?)," .
            "mp=LEAST(?,mp+COALESCE(DATEDIFF(?,recovered_on),0)*?)," .
            "stamina=LEAST(?,COALESCE(stamina,?)+COALESCE(DATEDIFF(?,recovered_on),0)*?)," .
            "recovered_on=? WHERE character_id=? AND (recovered_on IS NULL OR recovered_on<?)",
    )->execute([
        $stats["hp"], $today, $rules["hp"],
        $stats["mp"], $today, $rules["mp"],
        $rules["staminaMax"], $rules["staminaMax"], $today, $rules["stamina"],
        $today, $character, $today,
    ]);
}

function namyu_character_resources(int $character, ?array $stats = null): array
{
    $stats ??= namyu_resource_stats($character);
    namyu_apply_daily_recovery($character, $stats);
    $stmt = namyu_db()->prepare(
        "SELECT hp,mp,stamina FROM character_resources WHERE character_id=?",
    );
    $stmt->execute([$character]);
    $stored = $stmt->fetch();
    $rules = namyu_daily_rules();
    return [
        "hp" => max(
            0,
            min($stats["hp"], (int) ($stored["hp"] ?? $stats["hp"])),
        ),
        "mp" => max(
            0,
            min($stats["mp"], (int) ($stored["mp"] ?? $stats["mp"])),
        ),
        "maxHp" => $stats["hp"],
        "maxMp" => $stats["mp"],
        "stamina" => min($rules["staminaMax"], (int) ($stored["stamina"] ?? $rules["staminaMax"])),
        "maxStamina" => $rules["staminaMax"],
    ];
}

// 출정 입장 가능 여부. 가능하면 null, 아니면 이유.
function namyu_entry_blocker(int $character): ?string
{
    $resources = namyu_character_resources($character);
    if ($resources["stamina"] < 1) {
        return "기력이 없습니다. 내일 다시 회복됩니다.";
    }
    return null;
}

// 탐색·출정 입장 1회마다 기력 1. 남은 기력을 SQL에서 다시 확인한다.
function namyu_consume_entry(int $character): bool
{
    if (namyu_entry_blocker($character) !== null) {
        return false;
    }
    $max = namyu_daily_rules()["staminaMax"];
    $stmt = namyu_db()->prepare(
        "UPDATE character_resources SET stamina=LEAST(stamina,?)-1 WHERE character_id=? AND LEAST(stamina,?)>=1",
    );
    $stmt->execute([$max, $character, $max]);
    return $stmt->rowCount() === 1;
}

function namyu_store_character_resources(
    int $character,
    int $hp,
    int $mp,
    array $stats,
): void {
    $hp = max(0, min($stats["hp"], $hp));
    $before = namyu_db()->prepare(
        "SELECT hp FROM character_resources WHERE character_id=? FOR UPDATE",
    );
    $before->execute([$character]);
    $previous = $before->fetchColumn();
    namyu_db()
        ->prepare(
            "INSERT INTO character_resources(character_id,hp,mp) VALUES (?,?,?) ON DUPLICATE KEY UPDATE hp=VALUES(hp),mp=VALUES(mp)",
        )
        ->execute([
            $character,
            max(0, min($stats["hp"], $hp)),
            max(0, min($stats["mp"], $mp)),
        ]);
    if ($hp === 0 && ($previous === false || (int) $previous > 0)) {
        $nameQuery = namyu_db()->prepare(
            "SELECT name FROM characters WHERE id=?",
        );
        $nameQuery->execute([$character]);
        $name = mb_substr((string) $nameQuery->fetchColumn(), 0, 70);
        foreach (
            namyu_db()
                ->query(
                    'SELECT id FROM users WHERE active=1 AND role IN ("admin","owner")',
                )
                ->fetchAll(PDO::FETCH_COLUMN)
            as $admin
        ) {
            namyu_notify(
                (int) $admin,
                $name . " · 체력 0 — 전투 이탈/상태 확인",
                "/admin/adventure?tab=overview&fallen=" . $character,
            );
        }
    }
}

// Caller holds the owner's user/character locks and a transaction.
function namyu_consume_resource_item(
    int $user,
    int $character,
    int $item,
    int $quantity,
    array $current,
    array $stats,
    ?string $request = null,
): array {
    if ($quantity < 1 || $quantity > 99) {
        throw new RuntimeException("사용 수량은 1~99개입니다.");
    }
    $db = namyu_db();
    $stmt = $db->prepare(
        'SELECT name,hp_effect,mp_effect,stat_key,stat_effect FROM economy_items WHERE id=? AND status="published" AND can_use=1 FOR UPDATE',
    );
    $stmt->execute([$item]);
    $record = $stmt->fetch();
    if (!$record) {
        throw new RuntimeException("사용할 수 없는 아이템입니다.");
    }
    $reserved = $db->prepare(
        "SELECT COUNT(*) FROM room_furniture WHERE character_id=? AND item_id=?",
    );
    $reserved->execute([$character, $item]);
    $statGain = 0;
    $statUpdates = [];
    $statLabel = '';
    $fields = namyu_character_field_values($character);
    foreach (namyu_character_stats() as $stat) {
        if ($stat['key'] !== ($record['stat_key'] ?? '') || (int) ($record['stat_effect'] ?? 0) <= 0) continue;
        $key = $stat['key'];
        $before = (float) ($fields[$key] ?? $stat['default'] ?? $stat['min'] ?? 0);
        $after = min((float) ($stat['max'] ?? 100), $before + (int) $record['stat_effect'] * $quantity);
        $statGain = max(0, $after - $before);
        $statLabel = $stat['label'];
        if ($statGain > 0) {
            $statUpdates = [$key => (string) $after, '_item_stat_total' => (string) ((float) ($fields['_item_stat_total'] ?? 0) + $statGain)];
        }
    }
    $hp = max(
        0,
        min(
            $stats["hp"],
            $current["hp"] + (int) $record["hp_effect"] * $quantity,
        ),
    );
    $mp = max(
        0,
        min(
            $stats["mp"],
            $current["mp"] + (int) $record["mp_effect"] * $quantity,
        ),
    );
    if ($statGain == 0 && $hp === $current["hp"] && $mp === $current["mp"]) {
        throw new RuntimeException(
            "체력·마력·스탯에 변화가 없어 아이템을 사용하지 않았습니다.",
        );
    }
    $stmt = $db->prepare(
        "UPDATE character_inventory SET quantity=quantity-? WHERE character_id=? AND item_id=? AND quantity>=?",
    );
    $stmt->execute([
        $quantity,
        $character,
        $item,
        $quantity + (int) $reserved->fetchColumn(),
    ]);
    if ($stmt->rowCount() !== 1) {
        throw new RuntimeException("사용 가능한 아이템 수량이 부족합니다.");
    }
    if ($statUpdates !== []) {
        namyu_store_character_fields($character, $statUpdates);
        $stats = namyu_resource_stats($character);
    }
    namyu_store_character_resources($character, $hp, $mp, $stats);
    namyu_economy_log(
        $user,
        $character,
        "use",
        $item,
        $quantity,
        0,
        [
            "name" => $record["name"], "stat" => $record["stat_key"], "statGain" => $statGain,
            "hp" => $hp - $current["hp"],
            "mp" => $mp - $current["mp"],
        ],
        null,
        $request,
    );
    return [
        "hp" => $hp,
        "mp" => $mp,
        "stats" => $stats,
        "values" => namyu_battle_stat_values($character),
        "message" =>
            $record["name"] . ($statGain > 0 ? " / " . $statLabel . " +" . $statGain : "") .
            " 사용 · 체력 " .
            sprintf("%+d", $hp - $current["hp"]) .
            " · 마력 " .
            sprintf("%+d", $mp - $current["mp"]),
    ];
}

function namyu_use_inventory_item(
    int $user,
    int $item,
    int $quantity,
    string $request,
): void {
    if (!preg_match('/^[a-f0-9]{32}$/D', $request)) {
        throw new RuntimeException("요청을 확인해 주세요.");
    }
    $character = namyu_inventory_character($user);
    if (!$character) {
        throw new RuntimeException("캐릭터를 선택해 주세요.");
    }
    $db = namyu_db();
    $db->beginTransaction();
    try {
        $stmt = $db->prepare(
            "SELECT id FROM users WHERE id=? AND active=1 FOR UPDATE",
        );
        $stmt->execute([$user]);
        if (!$stmt->fetchColumn()) {
            throw new RuntimeException("로그인이 필요합니다.");
        }
        $stmt = $db->prepare(
            'SELECT id FROM characters WHERE id=? AND owner_id=? AND status="approved" FOR UPDATE',
        );
        $stmt->execute([$character, $user]);
        if (!$stmt->fetchColumn()) {
            throw new RuntimeException("소유 캐릭터를 확인해 주세요.");
        }
        if (namyu_party_busy_character($character)) {
            throw new RuntimeException("파티 출정 중인 캐릭터는 출정이 끝난 뒤 아이템을 사용해 주세요.");
        }
        $battle = namyu_adventure_state($user)["battle"] ?? [];
        if (
            ($battle["status"] ?? "") === "active" &&
            (int) ($battle["character"] ?? 0) === $character
        ) {
            throw new RuntimeException(
                "전투 중인 캐릭터의 아이템은 전투 화면에서 사용해 주세요.",
            );
        }
        $stmt = $db->prepare(
            "SELECT id FROM economy_logs WHERE user_id=? AND request_key=?",
        );
        $stmt->execute([$user, $request]);
        if ($stmt->fetchColumn()) {
            throw new RuntimeException("이미 처리된 요청입니다.");
        }
        $stats = namyu_resource_stats($character);
        namyu_consume_resource_item(
            $user,
            $character,
            $item,
            $quantity,
            namyu_character_resources($character, $stats),
            $stats,
            $request,
        );
        $db->commit();
    } catch (Throwable $error) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        throw $error;
    }
}
