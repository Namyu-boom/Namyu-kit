<?php
declare(strict_types=1);

// 파티 단위 조사·전투. 상태는 adventure_parties.state_json 한 곳에 두고,
// 모든 변경은 파티 행을 FOR UPDATE로 잠근 트랜잭션 안에서 처리한다.
// 잠금 순서: 파티 → 캐릭터 자원/인벤토리 (users 행은 잠그지 않는다).

function namyu_migrate_parties(): void
{
    $db = namyu_db();
    if (!$db->query("SELECT 1 FROM schema_migrations WHERE version='2026-10-26-daily-resources'")->fetchColumn()) {
        $columns = $db->query("SHOW COLUMNS FROM character_resources")->fetchAll(PDO::FETCH_COLUMN);
        foreach (
            [
                "stamina" => "INT UNSIGNED NULL",
                "recovered_on" => "DATE NULL",
                "entries_on" => "DATE NULL",
                "entries_today" => "INT UNSIGNED NOT NULL DEFAULT 0",
            ]
            as $column => $definition
        ) {
            if (!in_array($column, $columns, true)) {
                $db->exec("ALTER TABLE character_resources ADD COLUMN " . $column . " " . $definition);
            }
        }
        $db->exec("INSERT IGNORE INTO schema_migrations(version) VALUES ('2026-10-26-daily-resources')");
    }
    if (
        $db
            ->query(
                "SELECT 1 FROM schema_migrations WHERE version='2026-10-26-parties'",
            )
            ->fetchColumn()
    ) {
        return;
    }
    $db->exec(
        "CREATE TABLE IF NOT EXISTS adventure_parties (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,name VARCHAR(60) NOT NULL,kind ENUM('admin','member') NOT NULL DEFAULT 'admin',leader_character_id BIGINT UNSIGNED NULL,max_members TINYINT UNSIGNED NOT NULL DEFAULT 4,revision INT UNSIGNED NOT NULL DEFAULT 0,state_json LONGTEXT NOT NULL,created_by BIGINT UNSIGNED NULL,created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
    );
    $db->exec(
        "CREATE TABLE IF NOT EXISTS adventure_party_members (character_id BIGINT UNSIGNED PRIMARY KEY,party_id BIGINT UNSIGNED NOT NULL,user_id BIGINT UNSIGNED NOT NULL,joined_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,last_seen_at DATETIME NULL,UNIQUE KEY party_member_user (party_id,user_id),FOREIGN KEY(party_id) REFERENCES adventure_parties(id) ON DELETE CASCADE,FOREIGN KEY(character_id) REFERENCES characters(id) ON DELETE CASCADE,FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE CASCADE) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
    );
    $db->exec(
        "CREATE TABLE IF NOT EXISTS adventure_party_logs (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,party_id BIGINT UNSIGNED NOT NULL,body VARCHAR(500) NOT NULL,created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,INDEX party_log_recent (party_id,id),FOREIGN KEY(party_id) REFERENCES adventure_parties(id) ON DELETE CASCADE) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
    );
    $db->exec(
        "INSERT IGNORE INTO schema_migrations(version) VALUES ('2026-10-26-parties')",
    );
}

function namyu_party_config(?array $config = null): array
{
    $party = ($config ?? namyu_adventure_config())["party"] ?? [];
    return [
        "roundSeconds" => max(10, min(120, (int) ($party["roundSeconds"] ?? 40))),
        "proposalSeconds" => max(10, min(120, (int) ($party["proposalSeconds"] ?? 30))),
        "turns" => max(1, min(20, (int) ($party["turns"] ?? 3))),
        "hpScale" => max(0, min(2, (float) ($party["hpScale"] ?? 0.6))),
        "maxMembers" => max(2, min(8, (int) ($party["maxMembers"] ?? 4))),
        "allowMemberParties" => ($party["allowMemberParties"] ?? false) === true,
        "enabled" => ($party["enabled"] ?? true) === true,
    ];
}

function namyu_save_party_config(array $input): void
{
    $config = namyu_adventure_config();
    $values = [
        "roundSeconds" => [10, 120],
        "proposalSeconds" => [10, 120],
        "turns" => [1, 20],
        "hpScale" => [0, 2],
        "staminaMax" => [1, 100],
        "staminaDaily" => [0, 100],
        "hpDaily" => [0, 10000],
        "mpDaily" => [0, 10000],
        "maxMembers" => [2, 8],
    ];
    if (array_diff_key($values, $input) !== [] || !namyu_valid_numeric_fields($input, $values)) {
        throw new RuntimeException("파티 설정 값의 범위를 확인해 주세요.");
    }
    $config["party"] = [
        "roundSeconds" => (int) $input["roundSeconds"],
        "proposalSeconds" => (int) $input["proposalSeconds"],
        "turns" => (int) $input["turns"],
        "hpScale" => round((float) $input["hpScale"], 2),
        "maxMembers" => (int) $input["maxMembers"],
        "allowMemberParties" => ($input["allowMemberParties"] ?? "0") === "1",
        "enabled" => ($input["enabled"] ?? "1") === "1",
    ];
    $config["daily"] = [
        "staminaMax" => (int) $input["staminaMax"],
        "stamina" => (int) $input["staminaDaily"],
        "hp" => (int) $input["hpDaily"],
        "mp" => (int) $input["mpDaily"],
    ];
    namyu_db()
        ->prepare(
            "INSERT INTO settings (`key`,value_json) VALUES (?,?) ON DUPLICATE KEY UPDATE value_json=VALUES(value_json)",
        )
        ->execute([
            "adventure",
            json_encode($config, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
        ]);
}

function namyu_party_members(int $party): array
{
    $stmt = namyu_db()->prepare(
        "SELECT m.character_id AS characterId,m.user_id AS userId,c.name,c.image_path AS image,u.display_name AS userName,UNIX_TIMESTAMP(m.last_seen_at) AS lastSeen FROM adventure_party_members m JOIN characters c ON c.id=m.character_id JOIN users u ON u.id=m.user_id WHERE m.party_id=? ORDER BY m.joined_at,m.character_id",
    );
    $stmt->execute([$party]);
    return array_map(
        static fn(array $row): array => [
            "characterId" => (int) $row["characterId"],
            "userId" => (int) $row["userId"],
            "name" => (string) $row["name"],
            "image" => (string) ($row["image"] ?? ""),
            "userName" => (string) $row["userName"],
            "lastSeen" => (int) ($row["lastSeen"] ?? 0),
        ],
        $stmt->fetchAll(),
    );
}

function namyu_parties(): array
{
    $parties = namyu_db()
        ->query(
            "SELECT id,name,kind,leader_character_id AS leaderCharacterId,max_members AS maxMembers,state_json FROM adventure_parties ORDER BY kind,name,id",
        )
        ->fetchAll();
    foreach ($parties as &$party) {
        $party["id"] = (int) $party["id"];
        $party["maxMembers"] = (int) $party["maxMembers"];
        $state = json_decode((string) $party["state_json"], true) ?: [];
        $party["phase"] = (string) ($state["phase"] ?? "idle");
        $party["running"] = array_merge($state["participants"] ?? [], $state["ready"] ?? []);
        unset($party["state_json"]);
        $party["members"] = namyu_party_members($party["id"]);
    }
    return $parties;
}

function namyu_user_parties(int $user): array
{
    $stmt = namyu_db()->prepare(
        "SELECT p.id,p.name,m.character_id AS characterId FROM adventure_party_members m JOIN adventure_parties p ON p.id=m.party_id WHERE m.user_id=? ORDER BY p.name,p.id",
    );
    $stmt->execute([$user]);
    return array_map(
        static fn(array $row): array => [
            "id" => (int) $row["id"],
            "name" => (string) $row["name"],
            "characterId" => (int) $row["characterId"],
        ],
        $stmt->fetchAll(),
    );
}

function namyu_party_member_character(int $party, int $user): ?int
{
    $stmt = namyu_db()->prepare(
        "SELECT character_id FROM adventure_party_members WHERE party_id=? AND user_id=?",
    );
    $stmt->execute([$party, $user]);
    $character = $stmt->fetchColumn();
    return $character === false ? null : (int) $character;
}

// 출정(준비 포함) 중인 캐릭터는 개인 전투를 시작할 수 없다.
function namyu_party_busy_character(int $character): bool
{
    if (!namyu_party_config()["enabled"]) {
        return false;
    }
    $stmt = namyu_db()->prepare(
        "SELECT p.state_json FROM adventure_party_members m JOIN adventure_parties p ON p.id=m.party_id WHERE m.character_id=?",
    );
    $stmt->execute([$character]);
    $state = json_decode((string) ($stmt->fetchColumn() ?: "{}"), true) ?: [];
    return in_array($character, $state["participants"] ?? [], true) &&
        in_array($state["phase"] ?? "idle", ["exploring", "battle"], true);
}

function namyu_party_touch(int $party, int $user): void
{
    namyu_db()
        ->prepare(
            "UPDATE adventure_party_members SET last_seen_at=NOW() WHERE party_id=? AND user_id=?",
        )
        ->execute([$party, $user]);
}

function namyu_party_leader(array $row, array $members): int
{
    $ids = array_column($members, "characterId");
    $leader = (int) ($row["leader_character_id"] ?? 0);
    return in_array($leader, $ids, true) ? $leader : (int) ($ids[0] ?? 0);
}

// 파티 행을 잠그고 $change(&$state, $row, $members)를 실행한다.
// 상태가 바뀌었거나 로그가 쌓였을 때만 revision을 올려 저장한다.
function namyu_party_transaction(int $party, callable $change): mixed
{
    $db = namyu_db();
    $db->beginTransaction();
    try {
        $stmt = $db->prepare(
            "SELECT * FROM adventure_parties WHERE id=? FOR UPDATE",
        );
        $stmt->execute([$party]);
        $row = $stmt->fetch();
        if (!$row) {
            throw new RuntimeException("파티를 찾을 수 없습니다.");
        }
        $state = json_decode((string) $row["state_json"], true) ?: [];
        $before = json_encode($state);
        $result = $change($state, $row, namyu_party_members($party));
        $logs = $state["_logs"] ?? [];
        unset($state["_logs"]);
        if ($logs !== [] || json_encode($state) !== $before) {
            $db->prepare(
                "UPDATE adventure_parties SET state_json=?,revision=revision+1 WHERE id=?",
            )->execute([
                json_encode($state, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
                $party,
            ]);
            $insert = $db->prepare(
                "INSERT INTO adventure_party_logs(party_id,body) VALUES (?,?)",
            );
            foreach ($logs as $line) {
                $insert->execute([$party, mb_substr($line, 0, 500)]);
            }
        }
        $db->commit();
        return $result;
    } catch (Throwable $error) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        throw $error;
    }
}

function namyu_party_bump(int $party): void
{
    namyu_db()->prepare("UPDATE adventure_parties SET revision=revision+1 WHERE id=?")->execute([$party]);
}

function namyu_party_idle_state(): array
{
    return ["phase" => "idle"];
}

function namyu_party_name(array $members, int $character): string
{
    foreach ($members as $member) {
        if ($member["characterId"] === $character) {
            return $member["name"];
        }
    }
    return "알 수 없는 캐릭터";
}

// 마감된 라운드 정산·제안 판정. 자리 비운 참가자는 관리자가 직접 출정에서 제외한다.
function namyu_party_tick(array &$state, array $members): void
{
    $memberIds = array_column($members, "characterId");
    foreach (array_merge($state["participants"] ?? [], $state["ready"] ?? []) as $character) {
        if (!in_array($character, $memberIds, true) && ($state["phase"] ?? "idle") !== "idle") {
            namyu_party_remove_participant($state, $members, (int) $character, " 파티에서 빠졌습니다.");
        }
    }
    if (($state["phase"] ?? "idle") === "exploring" && isset($state["proposal"])) {
        namyu_party_settle_proposal($state, $members);
    }
    if (($state["phase"] ?? "idle") === "battle") {
        $battle = $state["battle"];
        $waiting = array_filter(
            $battle["actors"],
            static fn(array $actor, $id): bool => $actor["status"] === "alive" &&
                !isset($battle["choices"][$id]),
            ARRAY_FILTER_USE_BOTH,
        );
        if ($waiting === [] || time() >= (int) $battle["deadline"]) {
            namyu_party_resolve_round($state, $members);
        }
    }
}

function namyu_party_remove_participant(array &$state, array $members, int $character, string $reason): void
{
    $phase = $state["phase"] ?? "idle";
    $name = namyu_party_name($members, $character);
    if ($phase === "ready") {
        $state["ready"] = array_values(array_diff($state["ready"] ?? [], [$character]));
        $state["_logs"][] = $name . $reason;
        if ($state["ready"] === []) {
            $logs = $state["_logs"];
            $state = namyu_party_idle_state();
            $state["_logs"] = [...$logs, "준비한 멤버가 없어 출정 준비를 취소했습니다."];
        }
        return;
    }
    $state["participants"] = array_values(array_diff($state["participants"] ?? [], [$character]));
    if (isset($state["battle"]["actors"][$character]) && $state["battle"]["actors"][$character]["status"] === "alive") {
        $state["battle"]["actors"][$character]["status"] = "left";
    }
    $state["_logs"][] = $name . $reason;
    if ($state["participants"] === []) {
        $logs = $state["_logs"];
        $state = namyu_party_idle_state();
        $state["_logs"] = [...$logs, "참가자가 없어 출정을 마쳤습니다."];
        return;
    }
    if (isset($state["proposal"])) {
        unset($state["proposal"]["votes"][$character]);
        if ((int) $state["proposal"]["by"] === $character) {
            unset($state["proposal"]);
            $state["_logs"][] = "제안한 참가자가 빠져 제안이 취소되었습니다.";
        } else {
            namyu_party_settle_proposal($state, $members);
        }
    }
    if ($phase === "battle" && !namyu_party_finish_if_over($state)) {
        namyu_party_tick($state, $members);
    }
}

function namyu_party_start_battle(array &$state, array $members, array $monster, array $config): void
{
    $actors = [];
    $owners = array_column($members, "userId", "characterId");
    $images = array_column($members, "image", "characterId");
    foreach ($state["participants"] as $character) {
        $stats = namyu_resource_stats($character, $config);
        $resources = namyu_character_resources($character, $stats);
        foreach (["hp", "mp"] as $resource) {
            if ($config["recover"][$resource] ?? true) {
                $resources[$resource] = $stats[$resource];
            }
        }
        namyu_store_character_resources($character, $resources["hp"], $resources["mp"], $stats);
        $actors[$character] = [
            "user" => (int) $owners[$character],
            "name" => namyu_party_name($members, $character),
            "image" => (string) ($images[$character] ?? ""),
            "stats" => $stats,
            "values" => namyu_battle_stat_values($character),
            "skills" => namyu_character_skills($character, $config),
            "hp" => $resources["hp"],
            "mp" => $resources["mp"],
            "status" => $resources["hp"] > 0 ? "alive" : "ko",
        ];
    }
    $alive = count(array_filter($actors, static fn(array $actor): bool => $actor["status"] === "alive"));
    if ($alive === 0) {
        $state["_logs"][] = $monster["name"] . "을(를) 만났지만 싸울 수 있는 참가자가 없어 물러났습니다.";
        return;
    }
    $hp = max(1, (int) round($monster["hp"] * (1 + namyu_party_config($config)["hpScale"] * ($alive - 1))));
    $state["phase"] = "battle";
    $state["battle"] = [
        "round" => 1,
        "deadline" => time() + namyu_party_config($config)["roundSeconds"],
        "monster" => $monster,
        "enemyHp" => $hp,
        "enemyMaxHp" => $hp,
        "actors" => $actors,
        "choices" => [],
        "result" => "",
    ];
    $state["_logs"][] = $monster["name"] . " 출현! 체력 " . $hp . " · 1라운드 행동을 골라 주세요.";
}

function namyu_party_resolve_round(array &$state, array $members): void
{
    $battle = &$state["battle"];
    $monster = $battle["monster"];
    $defending = [];
    $lines = [];
    foreach ($battle["actors"] as $character => &$actor) {
        if ($actor["status"] !== "alive" || $battle["enemyHp"] === 0) {
            continue;
        }
        $choice = $battle["choices"][$character] ?? ["action" => "defend", "id" => "", "auto" => true];
        $action = $choice["action"];
        $name = $actor["name"];
        if ($action === "skill") {
            $skill = $actor["skills"][$choice["id"]] ?? null;
            if ($skill === null || $actor["mp"] < $skill["manaCost"] || $actor["hp"] <= (int) ($skill["healthCost"] ?? 0)) {
                $lines[] = $name . " 스킬을 쓸 수 없어 방어했습니다.";
                $action = "defend";
            } else {
                try {
                    $rolled = namyu_battle_formula($skill["formula"], $actor["values"] ?? [], $skill["stat"]);
                } catch (RuntimeException $error) {
                    if ($error instanceof PDOException) {
                        throw $error;
                    }
                    $rolled = null;
                }
            }
            if ($action === "skill" && $rolled === null) {
                $lines[] = $name . " " . $skill["name"] . " 스킬 설정 오류로 방어했습니다.";
                $action = "defend";
            } elseif ($action === "skill") {
                $actor["hp"] -= (int) ($skill["healthCost"] ?? 0);
                $actor["mp"] -= $skill["manaCost"];
                if ($skill["effect"] === "heal") {
                    $before = $actor["hp"];
                    $actor["hp"] = min($actor["stats"]["hp"], $actor["hp"] + $rolled);
                    $lines[] = $name . " · " . $skill["name"] . " → 체력 " . ($actor["hp"] - $before) . " 회복";
                } else {
                    $damage = max(0, $rolled - (int) ($monster["defense"] ?? 0));
                    $battle["enemyHp"] = max(0, $battle["enemyHp"] - $damage);
                    $lines[] = $name . " · " . $skill["name"] . " → " . $damage . " 피해";
                }
            }
        }
        if ($action === "item") {
            try {
                $effect = namyu_consume_resource_item(
                    $actor["user"],
                    (int) $character,
                    (int) $choice["id"],
                    1,
                    ["hp" => $actor["hp"], "mp" => $actor["mp"]],
                    $actor["stats"],
                );
                $actor["stats"] = $effect["stats"];
                $actor["values"] = $effect["values"];
                $actor["hp"] = $effect["hp"];
                $actor["mp"] = $effect["mp"];
                $lines[] = $name . " · " . $effect["message"];
            } catch (RuntimeException $error) {
                if ($error instanceof PDOException) {
                    throw $error;
                }
                $lines[] = $name . " 아이템 사용 실패(" . $error->getMessage() . ") · 방어했습니다.";
                $action = "defend";
            }
        }
        if ($action === "attack") {
            $damage = max(1, (int) $actor["stats"]["attack"] + random_int(-2, 2) - (int) ($monster["defense"] ?? 0));
            $battle["enemyHp"] = max(0, $battle["enemyHp"] - $damage);
            $lines[] = $name . " 공격 → " . $damage . " 피해";
        }
        if ($action === "flee") {
            $actor["status"] = "fled";
            $lines[] = $name . " 전투에서 도주했습니다.";
        }
        if ($action === "defend") {
            $defending[$character] = true;
            if (!empty($choice["auto"])) {
                $lines[] = $name . " 행동을 고르지 않아 자동으로 방어합니다.";
            } elseif (($choice["action"] ?? "") === "defend") {
                $lines[] = $name . " 방어 태세";
            }
        }
    }
    unset($actor);
    if ($battle["enemyHp"] > 0) {
        $targets = array_keys(array_filter($battle["actors"], static fn(array $actor): bool => $actor["status"] === "alive"));
        if ($targets !== []) {
            $target = $targets[array_rand($targets)];
            $actor = &$battle["actors"][$target];
            $received = max(1, (int) $monster["attack"] + random_int(-2, 2) - (int) ($actor["stats"]["defense"] ?? 0));
            if (isset($defending[$target])) {
                $received = max(1, (int) ceil($received / 3));
            }
            $actor["hp"] = max(0, $actor["hp"] - $received);
            $lines[] = $monster["name"] . "의 공격 → " . $actor["name"] . " " . $received . " 피해";
            if ($actor["hp"] === 0) {
                $actor["status"] = "ko";
                $lines[] = $actor["name"] . " 쓰러졌습니다.";
            }
            unset($actor);
        }
    }
    foreach ($battle["actors"] as $character => $actor) {
        if (in_array((int) $character, $state["participants"] ?? [], true) && in_array($actor["status"], ["alive", "ko", "fled"], true)) {
            namyu_store_character_resources((int) $character, $actor["hp"], $actor["mp"], $actor["stats"]);
        }
    }
    $state["_logs"][] = $battle["round"] . "라운드 · " . implode(" / ", $lines);
    unset($battle);
    if (!namyu_party_finish_if_over($state)) {
        $state["battle"]["round"]++;
        $state["battle"]["choices"] = [];
        $state["battle"]["deadline"] = time() + namyu_party_config()["roundSeconds"];
        if ($state["battle"]["round"] > 100) {
            namyu_party_end_battle($state, "lost", "100라운드가 지나 전투가 끝났습니다.");
        }
    }
}

function namyu_party_finish_if_over(array &$state): bool
{
    $battle = $state["battle"];
    if ($battle["enemyHp"] === 0) {
        namyu_party_reward($state);
        return true;
    }
    $statuses = array_column($battle["actors"], "status");
    if (in_array("alive", $statuses, true)) {
        return false;
    }
    if (in_array("ko", $statuses, true)) {
        namyu_party_end_battle($state, "lost", "모두 쓰러져 전투에서 패배했습니다.");
    } else {
        namyu_party_end_battle($state, "fled", "모두 전투에서 이탈했습니다.");
    }
    return true;
}

function namyu_party_end_battle(array &$state, string $result, string $line): void
{
    $state["battle"]["result"] = $result;
    $state["battle"]["choices"] = [];
    $state["phase"] = "exploring";
    $state["_logs"][] = $line;
    if ((int) ($state["turnsLeft"] ?? 1) <= 0) {
        namyu_party_finish_run($state, "모든 턴을 사용해 귀환합니다. 출정 종료.");
    }
}

// 출정을 끝내고 대기 상태로 돌아간다. 마지막 결과는 대기 화면에 남긴다.
function namyu_party_finish_run(array &$state, string $line): void
{
    $last = [
        "regionName" => (string) ($state["regionName"] ?? ""),
        "exploreResult" => $state["exploreResult"] ?? null,
        "battle" => isset($state["battle"]) ? ["monster" => $state["battle"]["monster"]["name"], "result" => $state["battle"]["result"]] : null,
    ];
    $logs = $state["_logs"] ?? [];
    $state = namyu_party_idle_state();
    $state["last"] = $last;
    $state["_logs"] = [...$logs, $line];
}

// 승리 보상은 끝까지 남은 참가자(쓰러진 캐릭터 포함)에게 각자 지급한다.
function namyu_party_reward(array &$state): void
{
    $monster = $state["battle"]["monster"];
    $names = [];
    foreach ($state["battle"]["actors"] as $character => $actor) {
        if (!in_array($actor["status"], ["alive", "ko"], true) || !in_array((int) $character, $state["participants"], true)) {
            continue;
        }
        namyu_credit_wallet($actor["user"], (int) $monster["reward"]);
        $rewardItem = (int) ($monster["rewardItem"] ?? 0);
        $drop =
            $rewardItem > 0 &&
            random_int(1, 100) <= ($monster["dropRate"] ?? 100) &&
            namyu_item($rewardItem) !== null;
        if ($drop) {
            namyu_character_add_inventory((int) $character, $rewardItem, (int) $monster["rewardQuantity"]);
        }
        namyu_economy_log(
            $actor["user"],
            (int) $character,
            "battle",
            $drop ? $rewardItem : 0,
            $drop ? (int) $monster["rewardQuantity"] : 0,
            (int) $monster["reward"],
            ["name" => $monster["name"], "party" => true],
        );
        $names[] = $actor["name"] . ($drop ? "(아이템 " . (int) $monster["rewardQuantity"] . "개)" : "");
    }
    namyu_party_end_battle(
        $state,
        "won",
        $monster["name"] . " 처치! 보상 " . (int) $monster["reward"] . " · 받은 사람: " . ($names ? implode(", ", $names) : "없음"),
    );
}

function namyu_party_explore(array &$state, array $members): void
{
    $region = null;
    foreach (namyu_explore_regions(false) as $candidate) {
        if ((int) $candidate["id"] === (int) $state["region"]) {
            $region = $candidate;
        }
    }
    if ($region === null) {
        throw new RuntimeException("공개된 지역이 아닙니다.");
    }
    $config = namyu_adventure_config();
    $selected = namyu_explore_pick($config, (int) $region["id"]);
    if ($selected["rewardItem"] > 0 && namyu_item($selected["rewardItem"]) === null) {
        throw new RuntimeException("결과 보상 아이템을 사용할 수 없습니다.");
    }
    $owners = array_column($members, "userId", "characterId");
    foreach ($state["participants"] as $character) {
        $user = (int) $owners[$character];
        if ($selected["rewardItem"] > 0) {
            namyu_character_add_inventory($character, $selected["rewardItem"], $selected["rewardQuantity"]);
        }
        namyu_credit_wallet($user, $selected["reward"]);
        namyu_economy_log($user, $character, "explore", (int) $selected["rewardItem"], $selected["rewardItem"] > 0 ? (int) $selected["rewardQuantity"] : 0, (int) $selected["reward"], ["name" => $selected["name"], "text" => $selected["text"], "party" => true]);
        namyu_db()
            ->prepare("INSERT INTO explore_logs(user_id,region_id,reward_item_id,reward_quantity) VALUES (?,?,?,?)")
            ->execute([$user, $region["id"], $selected["rewardItem"] ?: null, $selected["rewardItem"] > 0 ? $selected["rewardQuantity"] : 0]);
    }
    $state["exploreResult"] = [
        "kind" => "explore",
        "success" => true,
        "name" => $selected["name"],
        "text" => $selected["text"],
        "reward" => (int) $selected["reward"],
        "rewardItemName" => $selected["rewardItem"] > 0 ? (string) (namyu_item($selected["rewardItem"])["name"] ?? "") : "",
        "rewardQuantity" => (int) $selected["rewardQuantity"],
    ];
    unset($state["battle"]);
    $state["_logs"][] = "탐색 결과 · " . $selected["name"] . ($selected["reward"] > 0 ? " (참가자 각자 " . (int) $selected["reward"] . " 획득)" : "");
    $monsterId = (string) $selected["monster"];
    if (str_starts_with($monsterId, "group:")) {
        // 파티 전투는 아직 한 마리만 지원하므로 무리의 첫 몬스터와 싸운다.
        $monsterId = (string) ($config["groups"][substr($monsterId, 6)]["members"][0]["monster"] ?? "");
    }
    $monster = $monsterId !== "" ? $config["monsters"][$monsterId] ?? null : null;
    if ($monster !== null) {
        namyu_party_start_battle($state, $members, $monster, $config);
    }
}

// 출정 중 탐색·조사·귀환은 참가자 누구나 제안하고, 과반이 찬성하면 실행한다.
function namyu_party_proposal_need(array $state): int
{
    return intdiv(count($state["participants"] ?? []), 2) + 1;
}

function namyu_party_proposal_label(array $proposal, ?array $config = null): string
{
    return match ($proposal["kind"]) {
        "explore" => "탐색하기",
        "return" => "귀환하기",
        default => (($config ?? namyu_adventure_config())["clues"][$proposal["target"]]["name"] ?? "조사 지점") . " 조사",
    };
}

// 제안을 받을 수 있는지 미리 확인한다. 실행 직전에도 다시 확인한다.
function namyu_party_check_proposal(array $state, string $kind, string $target): void
{
    $config = namyu_adventure_config();
    if ($kind === "explore") {
        namyu_explore_pick($config, (int) $state["region"], true);
    } elseif ($kind === "investigate") {
        $clue = $config["clues"][$target] ?? null;
        if ($clue === null || (int) $clue["region"] !== (int) $state["region"]) {
            throw new RuntimeException("이 지역의 조사 지점이 아닙니다.");
        }
        $limit = (int) ($clue["uses"] ?? 0);
        if ($limit > 0 && (int) ($state["clueUses"][$target] ?? 0) >= $limit) {
            throw new RuntimeException("이번 출정에서 더 조사할 수 없는 지점입니다.");
        }
    } elseif ($kind !== "return") {
        throw new RuntimeException("지원하지 않는 제안입니다.");
    }
}

function namyu_party_settle_proposal(array &$state, array $members): void
{
    $proposal = $state["proposal"];
    $yes = count(array_filter($proposal["votes"]));
    $no = count($proposal["votes"]) - $yes;
    $need = namyu_party_proposal_need($state);
    $label = namyu_party_proposal_label($proposal);
    if ($yes >= $need) {
        unset($state["proposal"]);
        $state["_logs"][] = "가결 · " . $label . " (찬성 " . $yes . "명)";
        try {
            namyu_party_check_proposal($state, $proposal["kind"], $proposal["target"]);
            if ($proposal["kind"] === "return") {
                namyu_party_finish_run($state, "파티가 귀환했습니다. 출정 종료.");
                return;
            }
            // 탐색·조사는 1턴. 마지막 턴에 전투가 나면 전투가 끝난 뒤 귀환한다.
            $snapshot = $state;
            $state["turnsLeft"] = (int) ($state["turnsLeft"] ?? 1) - 1;
            try {
                if ($proposal["kind"] === "explore") {
                    namyu_party_explore($state, $members);
                } else {
                    namyu_party_investigate($state, $members, $proposal["target"]);
                }
            } catch (RuntimeException $error) {
                // 반쯤 바뀐 상태를 버리고 턴도 돌려준다(로그는 유지).
                $logs = $state["_logs"] ?? [];
                $state = $snapshot;
                $state["_logs"] = $logs;
                throw $error;
            }
            if ($state["phase"] === "exploring" && $state["turnsLeft"] <= 0) {
                namyu_party_finish_run($state, "모든 턴을 사용해 귀환합니다. 출정 종료.");
            } elseif ($state["phase"] !== "idle") {
                $state["_logs"][] = "남은 턴 " . max(0, $state["turnsLeft"]);
            }
        } catch (RuntimeException $error) {
            if ($error instanceof PDOException) {
                throw $error;
            }
            $state["_logs"][] = "실행하지 못했습니다: " . $error->getMessage();
        }
    } elseif ($no > count($state["participants"]) - $need) {
        unset($state["proposal"]);
        $state["_logs"][] = "부결 · " . $label . " (반대 " . $no . "명)";
    } elseif (time() >= (int) $proposal["deadline"]) {
        unset($state["proposal"]);
        $state["_logs"][] = "시간 초과 · " . $label . " 제안이 취소되었습니다. (찬성 " . $yes . " / 필요 " . $need . ")";
    }
}

function namyu_party_investigate(array &$state, array $members, string $id): void
{
    $config = namyu_adventure_config();
    $clue = $config["clues"][$id];
    $state["clueUses"][$id] = (int) ($state["clueUses"][$id] ?? 0) + 1;
    unset($state["battle"]);
    $owners = array_column($members, "userId", "characterId");
    if (random_int(1, 100) <= (int) ($clue["successRate"] ?? 100)) {
        $item = (int) ($clue["rewardItem"] ?? 0);
        $item = $item > 0 && namyu_item($item) !== null ? $item : 0;
        $quantity = (int) ($clue["rewardQuantity"] ?? 1);
        $reward = (int) ($clue["reward"] ?? 0);
        foreach ($state["participants"] as $character) {
            if ($item > 0) {
                namyu_character_add_inventory($character, $item, $quantity);
            }
            namyu_credit_wallet((int) $owners[$character], $reward);
            if ($item > 0 || $reward > 0) {
                namyu_economy_log((int) $owners[$character], $character, "investigate", $item, $item > 0 ? $quantity : 0, $reward, ["name" => $clue["name"], "party" => true]);
            }
        }
        $state["discovered"][$id] = true;
        $state["exploreResult"] = [
            "kind" => "investigate",
            "success" => true,
            "name" => $clue["name"],
            "text" => $clue["text"],
            "reward" => $reward,
            "rewardItemName" => $item > 0 ? (string) (namyu_item($item)["name"] ?? "") : "",
            "rewardQuantity" => $quantity,
        ];
        $state["_logs"][] = $clue["name"] . " 조사 성공!" . ($reward > 0 || $item > 0 ? " 참가자 각자 보상을 받았습니다." : "");
        return;
    }
    $damage = max(0, (int) ($clue["trapDamage"] ?? 0));
    $fallen = [];
    if ($damage > 0) {
        foreach ($state["participants"] as $character) {
            $stats = namyu_resource_stats($character, $config);
            $resources = namyu_character_resources($character, $stats);
            $hp = max(0, $resources["hp"] - $damage);
            namyu_store_character_resources($character, $hp, $resources["mp"], $stats);
            if ($hp === 0) {
                $fallen[] = namyu_party_name($members, $character);
            }
        }
    }
    $state["exploreResult"] = [
        "kind" => "investigate",
        "success" => false,
        "name" => $clue["name"],
        "text" => trim((string) ($clue["failText"] ?? "")) ?: "아무것도 찾지 못했습니다.",
        "trapDamage" => $damage,
    ];
    $state["_logs"][] = $clue["name"] . " 조사 실패" . ($damage > 0 ? " · 함정! 참가자 전원 " . $damage . " 피해" : "") . ($fallen ? " · 쓰러짐: " . implode(", ", $fallen) : "");
    $monster = ($clue["failMonster"] ?? "") !== "" ? $config["monsters"][$clue["failMonster"]] ?? null : null;
    if ($monster !== null) {
        namyu_party_start_battle($state, $members, $monster, $config);
    }
}

function namyu_party_action(int $user, int $party, string $action, array $input): void
{
    namyu_party_transaction($party, static function (array &$state, array $row, array $members) use ($user, $action, $input): void {
        $mine = null;
        foreach ($members as $member) {
            if ($member["userId"] === $user) {
                $mine = $member["characterId"];
            }
        }
        if ($mine === null) {
            throw new RuntimeException("이 파티의 멤버가 아닙니다.");
        }
        namyu_party_tick($state, $members);
        $phase = $state["phase"] ?? "idle";
        $name = namyu_party_name($members, $mine);
        $isLeader = namyu_party_leader($row, $members) === $mine;
        $participating = in_array($mine, $state["participants"] ?? [], true);
        if ($action === "open") {
            if ($phase !== "idle") {
                throw new RuntimeException("이미 출정 중입니다.");
            }
            if (!$isLeader) {
                throw new RuntimeException("파티장만 출정을 준비할 수 있습니다.");
            }
            $regionId = (int) ($input["region_id"] ?? 0);
            $region = null;
            foreach (namyu_explore_regions(false) as $candidate) {
                if ((int) $candidate["id"] === $regionId) {
                    $region = $candidate;
                }
            }
            if ($region === null) {
                throw new RuntimeException("출정할 지역을 선택해 주세요.");
            }
            $blocker = namyu_entry_blocker($mine);
            $state = [
                "phase" => "ready",
                "region" => $regionId,
                "regionName" => $region["name"],
                "ready" => $blocker === null ? [$mine] : [],
                "_logs" => [$name . "이(가) " . $region["name"] . " 출정을 준비합니다. 준비 완료를 눌러 주세요." . ($blocker !== null ? " (" . $name . ": " . $blocker . ")" : "")],
            ];
        } elseif ($action === "ready") {
            if ($phase !== "ready") {
                throw new RuntimeException("출정 준비 중이 아닙니다.");
            }
            if (in_array($mine, $state["ready"], true)) {
                $state["ready"] = array_values(array_diff($state["ready"], [$mine]));
                $state["_logs"][] = $name . " 준비 해제";
            } else {
                $blocker = namyu_entry_blocker($mine);
                if ($blocker !== null) {
                    throw new RuntimeException($blocker);
                }
                $state["ready"][] = $mine;
                $state["_logs"][] = $name . " 준비 완료";
            }
        } elseif ($action === "cancel" || $action === "depart") {
            if (!$isLeader) {
                throw new RuntimeException("파티장만 할 수 있습니다.");
            }
            if ($phase !== "ready") {
                throw new RuntimeException("출정 준비 중이 아닙니다.");
            }
            if ($action === "cancel") {
                $state = namyu_party_idle_state();
                $state["_logs"][] = $name . "이(가) 출정 준비를 취소했습니다.";
                return;
            }
            $entered = [];
            $owners = array_column($members, "userId", "characterId");
            foreach (array_unique($state["ready"]) as $character) {
                $personal = namyu_adventure_state((int) ($owners[$character] ?? 0))["battle"] ?? [];
                if (($personal["status"] ?? "") === "active" && (int) ($personal["character"] ?? 0) === $character) {
                    $state["_logs"][] = namyu_party_name($members, $character) . " · 개인 전투 중이라 이번 출정에서 빠집니다.";
                } elseif (namyu_consume_entry($character)) {
                    $entered[] = $character;
                } else {
                    $state["_logs"][] = namyu_party_name($members, $character) . " · 기력이 부족해 이번 출정에서 빠집니다.";
                }
            }
            if ($entered === []) {
                throw new RuntimeException("입장할 수 있는 멤버가 없습니다. 기력을 확인해 주세요.");
            }
            $state["phase"] = "exploring";
            $state["turnsLeft"] = namyu_party_config()["turns"];
            $state["participants"] = $entered;
            $state["discovered"] = [];
            $state["clueUses"] = [];
            unset($state["ready"]);
            $state["_logs"][] = $state["regionName"] . "(으)로 출발! 기력 1 소모 · " . $state["turnsLeft"] . "턴 · 참가 " . count($state["participants"]) . "명: " . implode(", ", array_map(static fn(int $id): string => namyu_party_name($members, $id), $state["participants"]));
        } elseif ($action === "propose") {
            if (!$participating || $phase !== "exploring") {
                throw new RuntimeException("출정에 참가 중일 때 제안할 수 있습니다.");
            }
            if (isset($state["proposal"])) {
                throw new RuntimeException("진행 중인 제안이 있습니다. 먼저 결정해 주세요.");
            }
            $kind = (string) ($input["kind"] ?? "");
            $target = $kind === "investigate" ? (string) ($input["id"] ?? "") : "";
            namyu_party_check_proposal($state, $kind, $target);
            $state["proposal"] = [
                "kind" => $kind,
                "target" => $target,
                "by" => $mine,
                "votes" => [$mine => true],
                "deadline" => time() + namyu_party_config()["proposalSeconds"],
            ];
            $state["_logs"][] = $name . "의 제안 · " . namyu_party_proposal_label($state["proposal"]) . " (찬성 " . namyu_party_proposal_need($state) . "명 필요)";
            namyu_party_settle_proposal($state, $members);
        } elseif ($action === "vote") {
            if (!$participating || !isset($state["proposal"])) {
                throw new RuntimeException("투표할 제안이 없습니다.");
            }
            if ((int) $state["proposal"]["by"] === $mine) {
                throw new RuntimeException("제안한 사람은 이미 찬성했습니다.");
            }
            $agree = ($input["agree"] ?? "") === "1";
            $state["proposal"]["votes"][$mine] = $agree;
            $state["_logs"][] = $name . ($agree ? " 찬성" : " 반대");
            namyu_party_settle_proposal($state, $members);
        } elseif ($action === "withdraw") {
            if ((int) ($state["proposal"]["by"] ?? 0) !== $mine) {
                throw new RuntimeException("내가 낸 제안만 철회할 수 있습니다.");
            }
            $state["_logs"][] = $name . "이(가) " . namyu_party_proposal_label($state["proposal"]) . " 제안을 철회했습니다.";
            unset($state["proposal"]);
        } elseif ($action === "choose") {
            $battle = $state["battle"] ?? [];
            if ($phase !== "battle" || ($battle["actors"][$mine]["status"] ?? "") !== "alive") {
                throw new RuntimeException("지금은 행동을 고를 수 없습니다.");
            }
            $choice = (string) ($input["choice"] ?? "");
            $id = (string) ($input["id"] ?? "");
            if (!in_array($choice, ["attack", "defend", "flee", "skill", "item"], true)) {
                throw new RuntimeException("지원하지 않는 행동입니다.");
            }
            if ($choice === "skill") {
                $skill = $battle["actors"][$mine]["skills"][$id] ?? null;
                if ($skill === null) {
                    throw new RuntimeException("사용할 수 없는 스킬입니다.");
                }
                if ($battle["actors"][$mine]["mp"] < $skill["manaCost"] || $battle["actors"][$mine]["hp"] <= (int) ($skill["healthCost"] ?? 0)) {
                    throw new RuntimeException("마력이 부족합니다.");
                }
            }
            $state["battle"]["choices"][$mine] = ["action" => $choice, "id" => $id];
            namyu_party_tick($state, $members);
        } elseif ($action === "leave_run") {
            if (!$participating) {
                throw new RuntimeException("출정에 참가 중이 아닙니다.");
            }
            namyu_party_remove_participant($state, $members, $mine, " 출정에서 빠졌습니다.");
        } else {
            throw new RuntimeException("지원하지 않는 행동입니다.");
        }
    });
}

// 폴링: 바뀐 게 없으면 null(204), 있으면 화면용 데이터.
function namyu_party_poll(int $party, int $user, int $revision, int $afterLog): ?array
{
    namyu_party_touch($party, $user);
    $stmt = namyu_db()->prepare("SELECT revision,state_json FROM adventure_parties WHERE id=?");
    $stmt->execute([$party]);
    $row = $stmt->fetch();
    if (!$row) {
        throw new RuntimeException("파티를 찾을 수 없습니다.");
    }
    $state = json_decode((string) $row["state_json"], true) ?: [];
    $due = match ($state["phase"] ?? "idle") {
        "battle" => (int) ($state["battle"]["deadline"] ?? 0),
        "exploring" => (int) ($state["proposal"]["deadline"] ?? PHP_INT_MAX),
        default => PHP_INT_MAX,
    };
    if (time() >= $due) {
        // 마감 판정은 잠금 안에서 다시 확인한다.
        namyu_party_transaction($party, static function (array &$locked, array $partyRow, array $members): void {
            namyu_party_tick($locked, $members);
        });
        $stmt->execute([$party]);
        $row = $stmt->fetch();
    }
    if ((int) $row["revision"] === $revision) {
        return null;
    }
    return namyu_party_view($party, $user, $afterLog);
}

function namyu_party_view(int $party, int $user, int $afterLog): array
{
    $stmt = namyu_db()->prepare("SELECT * FROM adventure_parties WHERE id=?");
    $stmt->execute([$party]);
    $row = $stmt->fetch();
    $state = json_decode((string) $row["state_json"], true) ?: [];
    $members = namyu_party_members($party);
    $mine = namyu_party_member_character($party, $user) ?? 0;
    $phase = $state["phase"] ?? "idle";
    $config = namyu_adventure_config();
    $leader = namyu_party_leader($row, $members);
    $view = [
        "rev" => (int) $row["revision"],
        "now" => time(),
        "party" => ["id" => (int) $row["id"], "name" => (string) $row["name"], "kind" => (string) $row["kind"]],
        "phase" => $phase,
        "regionName" => (string) ($state["regionName"] ?? ""),
        "me" => [
            "character" => $mine,
            "isLeader" => $leader === $mine,
            "participating" => in_array($mine, $state["participants"] ?? [], true),
            "ready" => in_array($mine, $state["ready"] ?? [], true),
        ],
        "turnsLeft" => isset($state["turnsLeft"]) ? max(0, (int) $state["turnsLeft"]) : null,
        "turns" => namyu_party_config($config)["turns"],
        "last" => $phase === "idle" ? $state["last"] ?? null : null,
        "members" => array_map(
            static fn(array $member): array => [
                "resources" => array_intersect_key(namyu_character_resources($member["characterId"]), array_flip(["hp", "maxHp", "stamina", "maxStamina"])),
                "character" => $member["characterId"],
                "name" => $member["name"],
                "image" => $member["image"],
                "userName" => $member["userName"],
                "online" => $member["lastSeen"] >= time() - 60,
                "leader" => $member["characterId"] === $leader,
                "ready" => in_array($member["characterId"], $state["ready"] ?? [], true),
                "participating" => in_array($member["characterId"], $state["participants"] ?? [], true),
            ],
            $members,
        ),
        "regions" => $phase === "idle"
            ? array_values(array_map(
                static fn(array $region): array => ["id" => (int) $region["id"], "name" => (string) $region["name"], "chapter" => namyu_region_rules($config, (int) $region["id"])["chapter"]],
                namyu_explore_regions(false),
            ))
            : [],
        "clues" => [],
        "proposal" => null,
        "exploreResult" => $state["exploreResult"] ?? null,
        "battle" => null,
        "skills" => [],
        "items" => [],
    ];
    if (in_array($phase, ["exploring", "battle"], true)) {
        foreach ($config["clues"] ?? [] as $id => $clue) {
            if ((int) $clue["region"] === (int) $state["region"]) {
                $found = !empty($state["discovered"][$id]);
                $limit = (int) ($clue["uses"] ?? 0);
                $view["clues"][] = [
                    "id" => (string) $id,
                    "name" => (string) $clue["name"],
                    "discovered" => $found,
                    "text" => $found ? (string) $clue["text"] : "",
                    "usesLeft" => $limit > 0 ? max(0, $limit - (int) ($state["clueUses"][$id] ?? 0)) : null,
                    "successRate" => (int) ($clue["successRate"] ?? 100),
                    "risky" => (int) ($clue["trapDamage"] ?? 0) > 0 || ($clue["failMonster"] ?? "") !== "",
                ];
            }
        }
    }
    if (isset($state["proposal"])) {
        $proposal = $state["proposal"];
        $yes = count(array_filter($proposal["votes"]));
        $view["proposal"] = [
            "label" => namyu_party_proposal_label($proposal, $config),
            "by" => namyu_party_name($members, (int) $proposal["by"]),
            "mine" => (int) $proposal["by"] === $mine,
            "yes" => $yes,
            "no" => count($proposal["votes"]) - $yes,
            "need" => namyu_party_proposal_need($state),
            "deadline" => (int) $proposal["deadline"],
            "myVote" => array_key_exists($mine, $proposal["votes"]) ? (bool) $proposal["votes"][$mine] : null,
            "voters" => array_map(
                static fn($character, $agree): array => ["name" => namyu_party_name($members, (int) $character), "agree" => (bool) $agree],
                array_keys($proposal["votes"]),
                $proposal["votes"],
            ),
        ];
    }
    if (isset($state["battle"])) {
        $battle = $state["battle"];
        $view["battle"] = [
            "round" => (int) $battle["round"],
            "deadline" => (int) $battle["deadline"],
            "result" => (string) $battle["result"],
            "monster" => [
                "name" => (string) $battle["monster"]["name"],
                "image" => (string) ($battle["monster"]["image"] ?? ""),
                "attack" => (int) $battle["monster"]["attack"],
                "defense" => (int) ($battle["monster"]["defense"] ?? 0),
            ],
            "enemyHp" => (int) $battle["enemyHp"],
            "enemyMaxHp" => (int) $battle["enemyMaxHp"],
            "actors" => array_values(array_map(
                static fn(array $actor, $character): array => [
                    "character" => (int) $character,
                    "name" => $actor["name"],
                    "image" => $actor["image"],
                    "hp" => (int) $actor["hp"],
                    "maxHp" => (int) $actor["stats"]["hp"],
                    "mp" => (int) $actor["mp"],
                    "maxMp" => (int) $actor["stats"]["mp"],
                    "status" => $actor["status"],
                    "chosen" => isset($battle["choices"][$character]),
                ],
                $battle["actors"],
                array_keys($battle["actors"]),
            )),
            "myChoice" => $battle["choices"][$mine]["action"] ?? null,
        ];
        $actor = $battle["actors"][$mine] ?? null;
        if ($actor !== null && $battle["result"] === "") {
            foreach ($actor["skills"] as $id => $skill) {
                $view["skills"][] = ["id" => (string) $id, "name" => (string) $skill["name"], "healthCost" => (int) ($skill["healthCost"] ?? 0), "manaCost" => (int) $skill["manaCost"], "effect" => (string) $skill["effect"]];
            }
            $items = namyu_db()->prepare('SELECT i.id,i.name,i.hp_effect,i.mp_effect,i.stat_key,i.stat_effect,ci.quantity FROM character_inventory ci JOIN economy_items i ON i.id=ci.item_id WHERE ci.character_id=? AND ci.quantity>0 AND i.status="published" AND i.can_use=1 ORDER BY i.name');
            $items->execute([$mine]);
            foreach ($items->fetchAll() as $item) {
                $view["items"][] = ["id" => (string) $item["id"], "name" => (string) $item["name"], "quantity" => (int) $item["quantity"], "hp" => (int) $item["hp_effect"], "mp" => (int) $item["mp_effect"], "stat" => (string) $item["stat_key"], "statEffect" => (int) $item["stat_effect"]];
            }
        }
    }
    $logs = namyu_db()->prepare(
        "SELECT id,body,created_at FROM (SELECT id,body,created_at FROM adventure_party_logs WHERE party_id=? AND id>? ORDER BY id DESC LIMIT 50) recent ORDER BY id",
    );
    $logs->execute([$party, $afterLog]);
    $view["logs"] = array_map(
        static fn(array $log): array => ["id" => (int) $log["id"], "body" => (string) $log["body"], "time" => substr((string) $log["created_at"], 11, 5)],
        $logs->fetchAll(),
    );
    return $view;
}

function namyu_party_add_member(int $party, int $character, int $max): void
{
    $db = namyu_db();
    $stmt = $db->prepare('SELECT owner_id FROM characters WHERE id=? AND status="approved" AND owner_id IS NOT NULL');
    $stmt->execute([$character]);
    $owner = (int) $stmt->fetchColumn();
    if ($owner < 1) {
        throw new RuntimeException("승인된 캐릭터를 선택해 주세요.");
    }
    $stmt = $db->prepare("SELECT COUNT(*) FROM adventure_party_members WHERE party_id=?");
    $stmt->execute([$party]);
    if ((int) $stmt->fetchColumn() >= $max) {
        throw new RuntimeException("파티 인원이 가득 찼습니다.");
    }
    $stmt = $db->prepare("SELECT 1 FROM adventure_party_members WHERE character_id=? OR (party_id=? AND user_id=?)");
    $stmt->execute([$character, $party, $owner]);
    if ($stmt->fetchColumn()) {
        throw new RuntimeException("이미 파티에 소속된 캐릭터이거나, 같은 회원의 캐릭터가 이 파티에 있습니다.");
    }
    $db->prepare("INSERT INTO adventure_party_members(party_id,character_id,user_id) VALUES (?,?,?)")->execute([$party, $character, $owner]);
    namyu_party_bump($party);
}

// 출정 중 멤버가 빠지면 진행 상태에서도 정리한다.
function namyu_party_remove_member(int $party, int $character): void
{
    namyu_party_transaction($party, static function (array &$state, array $row, array $members) use ($party, $character): void {
        if (in_array($character, array_merge($state["participants"] ?? [], $state["ready"] ?? []), true)) {
            namyu_party_remove_participant($state, $members, $character, " 파티에서 제외되었습니다.");
        }
        namyu_db()->prepare("DELETE FROM adventure_party_members WHERE party_id=? AND character_id=?")->execute([$party, $character]);
    });
    namyu_party_bump($party);
}

function namyu_party_create(string $name, string $kind, int $max, ?int $createdBy): int
{
    $name = trim($name);
    if ($name === "" || mb_strlen($name) > 60) {
        throw new RuntimeException("파티 이름은 1~60자로 입력해 주세요.");
    }
    namyu_db()
        ->prepare("INSERT INTO adventure_parties(name,kind,max_members,state_json,created_by) VALUES (?,?,?,?,?)")
        ->execute([$name, $kind, max(2, min(8, $max)), json_encode(namyu_party_idle_state()), $createdBy]);
    return (int) namyu_db()->lastInsertId();
}

function namyu_party_admin_action(array $input): void
{
    $action = (string) ($input["action"] ?? "");
    $party = (int) ($input["party_id"] ?? 0);
    $character = (int) ($input["character_id_member"] ?? 0);
    if ($action === "party_create") {
        namyu_party_create((string) ($input["name"] ?? ""), "admin", (int) ($input["max_members"] ?? namyu_party_config()["maxMembers"]), (int) namyu_current_user()["id"]);
        return;
    }
    $stmt = namyu_db()->prepare("SELECT max_members FROM adventure_parties WHERE id=?");
    $stmt->execute([$party]);
    $max = $stmt->fetchColumn();
    if ($max === false) {
        throw new RuntimeException("파티를 찾을 수 없습니다.");
    }
    if ($action === "party_update") {
        $name = trim((string) ($input["name"] ?? ""));
        if ($name === "" || mb_strlen($name) > 60) {
            throw new RuntimeException("파티 이름은 1~60자로 입력해 주세요.");
        }
        namyu_db()->prepare("UPDATE adventure_parties SET name=?,max_members=?,revision=revision+1 WHERE id=?")->execute([$name, max(2, min(8, (int) ($input["max_members"] ?? 4))), $party]);
    } elseif ($action === "party_member_add") {
        namyu_party_add_member($party, $character, (int) $max);
    } elseif ($action === "party_member_remove") {
        namyu_party_remove_member($party, $character);
    } elseif ($action === "party_leader") {
        namyu_db()->prepare("UPDATE adventure_parties p JOIN adventure_party_members m ON m.party_id=p.id AND m.character_id=? SET p.leader_character_id=m.character_id,p.revision=p.revision+1 WHERE p.id=?")->execute([$character, $party]);
    } elseif ($action === "party_run_remove") {
        namyu_party_transaction($party, static function (array &$state, array $row, array $members) use ($character): void {
            if (!in_array($character, array_merge($state["participants"] ?? [], $state["ready"] ?? []), true)) {
                throw new RuntimeException("출정에 참가 중인 캐릭터가 아닙니다.");
            }
            namyu_party_remove_participant($state, $members, $character, " 관리자에 의해 출정에서 제외되었습니다.");
        });
    } elseif ($action === "party_reset") {
        namyu_party_transaction($party, static function (array &$state): void {
            $state = namyu_party_idle_state();
            $state["_logs"][] = "관리자가 출정을 강제로 종료했습니다.";
        });
    } elseif ($action === "party_delete") {
        namyu_db()->prepare("DELETE FROM adventure_parties WHERE id=?")->execute([$party]);
    } else {
        throw new RuntimeException("지원하지 않는 행동입니다.");
    }
}

// 설정에서 회원 파티를 허용했을 때만 쓰는 만들기·참가·탈퇴.
function namyu_party_member_action(int $user, string $action, array $input): int
{
    $config = namyu_party_config();
    if (!$config["allowMemberParties"]) {
        throw new RuntimeException("회원 파티 기능이 꺼져 있습니다.");
    }
    $party = (int) ($input["party_id"] ?? 0);
    if ($action === "member_create" || $action === "member_join") {
        $character = (int) ($input["character_id"] ?? 0);
        if (!in_array($character, array_map("intval", array_column(namyu_owned_characters($user), "id")), true)) {
            throw new RuntimeException("소유한 승인 캐릭터를 선택해 주세요.");
        }
        if ($action === "member_create") {
            namyu_db()->beginTransaction();
            try {
                $party = namyu_party_create((string) ($input["name"] ?? ""), "member", $config["maxMembers"], $user);
                namyu_party_add_member($party, $character, $config["maxMembers"]);
                namyu_db()->prepare("UPDATE adventure_parties SET leader_character_id=? WHERE id=?")->execute([$character, $party]);
                namyu_db()->commit();
            } catch (Throwable $error) {
                namyu_db()->rollBack();
                throw $error;
            }
            return $party;
        }
        $stmt = namyu_db()->prepare('SELECT max_members FROM adventure_parties WHERE id=? AND kind="member"');
        $stmt->execute([$party]);
        $max = $stmt->fetchColumn();
        if ($max === false) {
            throw new RuntimeException("참가할 수 있는 파티가 아닙니다.");
        }
        namyu_party_add_member($party, $character, (int) $max);
        return $party;
    }
    if ($action === "member_leave") {
        $character = namyu_party_member_character($party, $user);
        $stmt = namyu_db()->prepare('SELECT kind FROM adventure_parties WHERE id=?');
        $stmt->execute([$party]);
        if ($character === null || $stmt->fetchColumn() !== "member") {
            throw new RuntimeException("관리자가 편성한 파티는 관리자에게 탈퇴를 요청해 주세요.");
        }
        namyu_party_remove_member($party, $character);
        $empty = namyu_db()->prepare("SELECT COUNT(*) FROM adventure_party_members WHERE party_id=?");
        $empty->execute([$party]);
        if ((int) $empty->fetchColumn() === 0) {
            namyu_db()->prepare("DELETE FROM adventure_parties WHERE id=?")->execute([$party]);
        }
        return 0;
    }
    throw new RuntimeException("지원하지 않는 행동입니다.");
}

function namyu_open_member_parties(): array
{
    return array_values(array_filter(
        namyu_parties(),
        static fn(array $party): bool => $party["kind"] === "member" && count($party["members"]) < $party["maxMembers"],
    ));
}
