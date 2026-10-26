<?php
declare(strict_types=1);

// 지역·탐색 결과·조사 지점을 시트(CSV) 한 장으로 내려받고 일괄 등록한다.
// 등록은 지역+이름이 같으면 수정, 없으면 새로 만든다. 오류가 한 줄이라도 있으면 아무것도 반영하지 않는다.

const NAMYU_SHEET_COLUMNS = ["종류", "챕터", "지역", "이름", "내용", "가중치", "성공률", "출정당횟수", "보상재화", "보상아이템", "보상수량", "실패문구", "함정피해", "몬스터", "전투확률"];

function namyu_adventure_save_config(array $config): void
{
    namyu_db()
        ->prepare("INSERT INTO settings (`key`,value_json) VALUES (?,?) ON DUPLICATE KEY UPDATE value_json=VALUES(value_json)")
        ->execute(["adventure", json_encode($config, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)]);
}

function namyu_adventure_sheet_rows(bool $sample = false): array
{
    if ($sample) {
        return [
            ["지역", "1장", "고요한 숲", "안개가 낀 숲입니다.", "", "", "", "", "", "", "", "", "", "", "30"],
            ["탐색결과", "", "고요한 숲", "약초 발견", "풀숲에서 약초를 찾았다.", "3", "", "", "10", "약초", "1", "", "", "", ""],
            ["조사지점", "", "고요한 숲", "오래된 나무", "나무 밑동에서 낡은 지도를 찾았다.", "", "70", "1", "20", "", "", "뿌리에 걸려 넘어졌다.", "5", "", ""],
        ];
    }
    $config = namyu_adventure_config();
    $regions = array_column(namyu_explore_regions(true), "name", "id");
    $items = array_column(namyu_items(), "name", "id");
    // 몬스터 무리는 "무리:이름"으로 내보낸다.
    $monster = static fn(string $id): string => str_starts_with($id, "group:")
        ? (isset($config["groups"][substr($id, 6)]) ? "무리:" . $config["groups"][substr($id, 6)]["name"] : "")
        : (string) ($config["monsters"][$id]["name"] ?? "");
    $rows = [];
    foreach ($regions as $id => $name) {
        $rules = namyu_region_rules($config, (int) $id);
        $rows[] = ["지역", $rules["chapter"], $name, "", "", "", "", "", "", "", "", "", "", "", $rules["battleRate"] ?? ""];
    }
    foreach ($config["outcomes"] ?? [] as $entry) {
        $rows[] = ["탐색결과", "", $regions[$entry["region"]] ?? "", $entry["name"], $entry["text"] ?? "", $entry["weight"] ?? 1, "", "", $entry["reward"] ?? 0, $items[$entry["rewardItem"] ?? 0] ?? "", $entry["rewardQuantity"] ?? 1, "", "", $monster((string) ($entry["monster"] ?? "")), ""];
    }
    foreach ($config["clues"] ?? [] as $entry) {
        $rows[] = ["조사지점", "", $regions[$entry["region"]] ?? "", $entry["name"], $entry["text"] ?? "", "", $entry["successRate"] ?? 100, $entry["uses"] ?? 1, $entry["reward"] ?? 0, $items[$entry["rewardItem"] ?? 0] ?? "", $entry["rewardQuantity"] ?? 1, $entry["failText"] ?? "", $entry["trapDamage"] ?? 0, $monster((string) ($entry["failMonster"] ?? "")), ""];
    }
    return $rows;
}

function namyu_adventure_sheet_send(bool $sample): void
{
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    header("Content-Type: text/csv; charset=utf-8");
    header('Content-Disposition: attachment; filename="adventure-' . ($sample ? "sample" : date("Ymd")) . '.csv"');
    header("Cache-Control: no-store");
    $out = fopen("php://output", "w");
    fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, NAMYU_SHEET_COLUMNS, ",", '"', "");
    foreach (namyu_adventure_sheet_rows($sample) as $row) {
        // 엑셀이 수식으로 해석하지 않도록 =,+,-,@ 로 시작하는 글은 작은따옴표를 붙인다.
        fputcsv($out, array_map(static fn($cell): string => preg_match('/^[=+\-@\t\r]/', (string) $cell) && !is_numeric($cell) ? "'" . $cell : (string) $cell, $row), ",", '"', "");
    }
    fclose($out);
    exit();
}

function namyu_adventure_sheet_read(string $path): array
{
    $content = (string) file_get_contents($path);
    if (str_starts_with($content, "\xEF\xBB\xBF")) {
        $content = substr($content, 3);
    }
    if (!mb_check_encoding($content, "UTF-8")) {
        // 엑셀에서 "CSV"로 저장하면 한글이 CP949로 저장된다.
        $content = (string) mb_convert_encoding($content, "UTF-8", "CP949");
    }
    $stream = fopen("php://temp", "r+");
    fwrite($stream, $content);
    rewind($stream);
    $rows = [];
    while (($row = fgetcsv($stream, null, ",", '"', "")) !== false) {
        $rows[] = array_map(static fn($cell): string => trim((string) $cell), $row);
        if (count($rows) > 5001) {
            throw new RuntimeException("한 번에 5000줄까지 올릴 수 있습니다.");
        }
    }
    fclose($stream);
    return $rows;
}

// 반환: ['errors' => [...], 'counts' => [...]]
function namyu_adventure_sheet_import(string $path): array
{
    $rows = namyu_adventure_sheet_read($path);
    $header = array_shift($rows) ?? [];
    $index = array_flip($header);
    foreach (["종류", "지역", "이름"] as $required) {
        if (!isset($index[$required])) {
            return ["errors" => ["첫 줄에 '" . $required . "' 열이 없습니다. 양식을 내려받아 열 이름을 그대로 써 주세요."], "counts" => []];
        }
    }
    $records = [];
    foreach ($rows as $number => $row) {
        // 내보낼 때 수식 방지로 붙인 작은따옴표만 뗀다.
        $cell = static fn(string $column): string => preg_replace("/^'(?=[=+\-@\t\r])/", "", $row[$index[$column] ?? -1] ?? "");
        if (implode("", $row) === "") {
            continue;
        }
        $records[] = ["line" => $number + 2, "kind" => $cell("종류"), "cell" => $cell];
    }
    // 지역 줄을 먼저 처리해야 같은 시트의 결과·조사 지점이 새 지역을 찾을 수 있다.
    usort($records, static fn(array $a, array $b): int => ($a["kind"] !== "지역") <=> ($b["kind"] !== "지역") ?: $a["line"] <=> $b["line"]);
    $errors = [];
    $counts = ["지역" => 0, "탐색결과" => 0, "조사지점" => 0];
    $db = namyu_db();
    $db->beginTransaction();
    try {
        foreach ($records as $record) {
            try {
                namyu_adventure_sheet_apply($record["kind"], $record["cell"]);
                $counts[$record["kind"]]++;
            } catch (RuntimeException $error) {
                if ($error instanceof PDOException) {
                    throw $error;
                }
                $errors[] = $record["line"] . "행: " . $error->getMessage();
                if (count($errors) >= 50) {
                    $errors[] = "오류가 많아 50개까지만 표시합니다.";
                    break;
                }
            }
        }
        if ($errors !== []) {
            $db->rollBack();
        } else {
            $db->commit();
        }
    } catch (Throwable $error) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        throw $error;
    }
    return ["errors" => $errors, "counts" => $counts];
}

function namyu_adventure_sheet_apply(string $kind, callable $cell): void
{
    $regionName = $cell("지역");
    $regionList = namyu_explore_regions(true);
    if ($regionName !== "" && count(array_keys(array_column($regionList, "name"), $regionName, true)) > 1) {
        throw new RuntimeException("'" . $regionName . "' 이름의 지역이 여러 개 있습니다. 지역 이름을 서로 다르게 바꿔 주세요.");
    }
    $regions = array_column($regionList, "id", "name");
    if ($kind === "지역") {
        if ($regionName === "") {
            throw new RuntimeException("지역 이름을 입력해 주세요.");
        }
        $regionId = (int) ($regions[$regionName] ?? 0);
        if ($regionId === 0) {
            $regionId = (int) namyu_save_explore_region(["name" => $regionName, "description" => $cell("내용"), "status" => "published"]);
            if ($regionId === 0) {
                throw new RuntimeException("지역을 만들지 못했습니다. 이름을 확인해 주세요.");
            }
        } elseif ($cell("내용") !== "") {
            namyu_db()->prepare("UPDATE explore_regions SET description=? WHERE id=?")->execute([mb_substr($cell("내용"), 0, 20000), $regionId]);
        }
        $rate = $cell("전투확률");
        if ($rate !== "" && (!is_numeric($rate) || (float) $rate < 0 || (float) $rate > 100)) {
            throw new RuntimeException("전투확률은 0~100 사이 숫자로 입력해 주세요.");
        }
        $config = namyu_adventure_config();
        $config["regionRules"][$regionId] = ["chapter" => mb_substr($cell("챕터"), 0, 60), "battleRate" => $rate === "" ? null : (int) $rate];
        namyu_adventure_save_config($config);
        return;
    }
    $types = ["탐색결과" => "outcomes", "조사지점" => "clues"];
    if (!isset($types[$kind])) {
        throw new RuntimeException("종류는 지역, 탐색결과, 조사지점 중 하나여야 합니다.");
    }
    $configKind = $types[$kind];
    $regionId = (int) ($regions[$regionName] ?? 0);
    if ($regionId === 0) {
        throw new RuntimeException("'" . $regionName . "' 지역이 없습니다. 지역 줄을 먼저 추가해 주세요.");
    }
    $name = $cell("이름");
    $config = namyu_adventure_config();
    $input = ["kind" => $configKind, "name" => $name, "region" => $regionId, "text" => $cell("내용")];
    foreach ($config[$configKind] ?? [] as $id => $entry) {
        if ((int) $entry["region"] === $regionId && $entry["name"] === $name) {
            $input["id"] = (string) $id;
        }
    }
    $numbers = $configKind === "outcomes"
        ? ["가중치" => "weight", "보상재화" => "reward", "보상수량" => "rewardQuantity"]
        : ["성공률" => "successRate", "출정당횟수" => "uses", "보상재화" => "reward", "보상수량" => "rewardQuantity", "함정피해" => "trapDamage"];
    foreach ($numbers as $column => $field) {
        $value = $cell($column);
        if ($value === "") {
            continue;
        }
        if (!is_numeric($value)) {
            throw new RuntimeException($column . "은(는) 숫자로 입력해 주세요.");
        }
        $input[$field] = (int) $value;
    }
    // 이름으로 id를 찾는다. 같은 이름이 둘 이상이면 어느 쪽인지 알 수 없으므로 오류.
    $findByName = static function (array $names, string $name, string $label): string {
        $ids = array_keys($names, $name, true);
        if ($ids === []) {
            throw new RuntimeException("'" . $name . "' " . $label . "이(가) 없습니다.");
        }
        if (count($ids) > 1) {
            throw new RuntimeException("'" . $name . "' 이름의 " . $label . "이(가) " . count($ids) . "개 있습니다. 이름을 서로 다르게 바꿔 주세요.");
        }
        return (string) $ids[0];
    };
    $itemName = $cell("보상아이템");
    if ($itemName !== "") {
        $input["rewardItem"] = (int) $findByName(array_column(namyu_items(), "name", "id"), $itemName, "아이템");
    }
    $monsterName = $cell("몬스터");
    if ($monsterName !== "") {
        if (str_starts_with($monsterName, "무리:")) {
            if ($configKind !== "outcomes") {
                throw new RuntimeException("조사 지점 실패 몬스터에는 무리를 쓸 수 없습니다.");
            }
            $groupNames = array_map(static fn(array $group): string => (string) $group["name"], $config["groups"] ?? []);
            $input["monster"] = "group:" . $findByName($groupNames, mb_substr($monsterName, 3), "몬스터 무리");
        } else {
            $monsterNames = array_map(static fn(array $monster): string => (string) $monster["name"], $config["monsters"] ?? []);
            $input[$configKind === "outcomes" ? "monster" : "failMonster"] = $findByName($monsterNames, $monsterName, "몬스터");
        }
    }
    if ($configKind === "clues") {
        $input["failText"] = $cell("실패문구");
    }
    namyu_save_adventure_config($input);
}
