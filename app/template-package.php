<?php
declare(strict_types=1);

function namyu_template_zip(): ZipArchive
{
    if (!class_exists("ZipArchive")) {
        throw new RuntimeException("서버의 PHP ZIP 확장을 활성화해 주세요.");
    }
    return new ZipArchive();
}

function namyu_export_template_package(string $key, bool $common): string
{
    $pages = namyu_editable_pages();
    if (!isset($pages[$key])) {
        throw new RuntimeException("페이지를 선택해 주세요.");
    }
    $documents = [];
    foreach (
        array_unique(
            array_merge(
                [$key],
                $common ? ["common-header", "common-footer"] : [],
            ),
        )
        as $source
    ) {
        $documents[] = [
            "label" => $pages[$source]["label"] ?? $source,
            "source" => isset(
                namyu_system_pages()[namyu_template_source($source)],
            )
                ? namyu_template_source($source)
                : "home",
            "document" => namyu_page_document($source),
        ];
    }
    $json = json_encode(
        [
            "format" => "namyu-template",
            "version" => 1,
            "documents" => $documents,
        ],
        JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR,
    );
    if (strlen($json) > 2 * 1024 * 1024) {
        throw new RuntimeException("템플릿 문서는 2MB 이하만 지원합니다.");
    }
    preg_match_all(
        "~/media\?file=([a-f0-9]{32}(?:-thumb)?\.(?:png|jpe?g|webp|gif))~",
        $json,
        $matches,
    );
    $zip = namyu_template_zip();
    $path = tempnam(sys_get_temp_dir(), "namyu-template-");
    try {
        if (
            $path === false ||
            $zip->open($path, ZipArchive::OVERWRITE) !== true
        ) {
            throw new RuntimeException("ZIP 생성 실패");
        }
        $zip->addFromString("template.json", $json);
        $total = strlen($json);
        foreach (array_unique($matches[1]) as $file) {
            $image = namyu_data_path("uploads/" . $file);
            if (!is_file($image) || is_link($image)) {
                throw new RuntimeException("이미지 파일이 없습니다: " . $file);
            }
            if (filesize($image) > 20 * 1024 * 1024) {
                throw new RuntimeException(
                    "이미지 한 장은 20MB 이하만 지원합니다.",
                );
            }
            $total += filesize($image);
            if ($total > 80 * 1024 * 1024) {
                throw new RuntimeException(
                    "템플릿 패키지는 80MB 이하만 지원합니다.",
                );
            }
            $zip->addFile($image, "images/" . $file);
        }
        if (!$zip->close()) {
            throw new RuntimeException("ZIP 저장 실패");
        }
        if (filesize($path) > 80 * 1024 * 1024) {
            throw new RuntimeException("템플릿 ZIP은 80MB 이하만 지원합니다.");
        }
        return $path;
    } catch (Throwable $error) {
        if (is_string($path) && is_file($path)) {
            unlink($path);
        }
        throw $error;
    }
}

function namyu_import_template_package(string $path): array
{
    $zip = namyu_template_zip();
    if (filesize($path) > 80 * 1024 * 1024 || $zip->open($path) !== true) {
        throw new RuntimeException("80MB 이하의 템플릿 ZIP을 선택해 주세요.");
    }
    $created = [];
    $db = namyu_db();
    try {
        if ($zip->numFiles > 500) {
            throw new RuntimeException("파일 수가 너무 많습니다.");
        }
        $names = [];
        $total = 0;
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $stat = $zip->statIndex($i);
            $name = $stat["name"];
            if (
                isset($names[$name]) ||
                !preg_match(
                    '~^(?:template\.json|images/[a-f0-9]{32}(?:-thumb)?\.(?:png|jpe?g|webp|gif))$~D',
                    $name,
                )
            ) {
                throw new RuntimeException("허용되지 않는 ZIP 구성입니다.");
            }
            $names[$name] = true;
            $total += $stat["size"];
            if ($stat["size"] > 20 * 1024 * 1024 || $total > 80 * 1024 * 1024) {
                throw new RuntimeException(
                    "압축 해제 크기 제한을 초과했습니다.",
                );
            }
        }
        $raw = $zip->getFromName("template.json", 2 * 1024 * 1024 + 1);
        if (!is_string($raw) || strlen($raw) > 2 * 1024 * 1024) {
            throw new RuntimeException("템플릿 문서가 없거나 너무 큽니다.");
        }
        $package = json_decode($raw, true, 64, JSON_THROW_ON_ERROR);
        if (
            ($package["format"] ?? "") !== "namyu-template" ||
            ($package["version"] ?? 0) !== 1 ||
            !is_array($package["documents"] ?? null) ||
            count($package["documents"]) < 1 ||
            count($package["documents"]) > 3
        ) {
            throw new RuntimeException("지원하지 않는 템플릿 형식입니다.");
        }
        $documents = [];
        foreach ($package["documents"] as $entry) {
            $source = (string) ($entry["source"] ?? "");
            if (
                !isset(namyu_editable_pages()[$source]) ||
                str_starts_with($source, "saved-")
            ) {
                throw new RuntimeException("지원하지 않는 페이지 유형입니다.");
            }
            $document = namyu_validate_page_document(
                $entry["document"] ?? null,
                $source,
            );
            if ($document === null) {
                throw new RuntimeException("템플릿 문서를 확인해 주세요.");
            }
            $documents[] = [
                "source" => $source,
                "label" => mb_substr(
                    trim((string) ($entry["label"] ?? "불러온 템플릿")),
                    0,
                    90,
                ),
                "document" => $document,
            ];
        }
        $serialized = json_encode(
            $documents,
            JSON_UNESCAPED_SLASHES |
                JSON_UNESCAPED_UNICODE |
                JSON_THROW_ON_ERROR,
        );
        preg_match_all(
            "~/media\?file=([a-f0-9]{32}(?:-thumb)?\.(?:png|jpe?g|webp|gif))~",
            $serialized,
            $matches,
        );
        $map = [];
        foreach (array_unique($matches[1]) as $file) {
            $bytes = $zip->getFromName("images/" . $file);
            if (!is_string($bytes)) {
                throw new RuntimeException("필요한 이미지가 누락되었습니다.");
            }
            $info = @getimagesizefromstring($bytes);
            $ext = strtolower(pathinfo($file, PATHINFO_EXTENSION));
            $mime = [
                "png" => "image/png",
                "jpg" => "image/jpeg",
                "jpeg" => "image/jpeg",
                "webp" => "image/webp",
                "gif" => "image/gif",
            ][$ext];
            if (
                !$info ||
                $info["mime"] !== $mime ||
                $info[0] * $info[1] > 25000000
            ) {
                throw new RuntimeException("올바르지 않은 이미지입니다.");
            }
            $name = bin2hex(random_bytes(16)) . "." . $ext;
            $target = namyu_data_path("uploads/" . $name);
            $handle = fopen($target, "xb");
            if ($handle === false) {
                throw new RuntimeException("이미지 저장 실패");
            }
            $created[] = $target;
            try {
                if (fwrite($handle, $bytes) !== strlen($bytes)) {
                    throw new RuntimeException("이미지 저장 실패");
                }
            } finally {
                fclose($handle);
            }
            $map[$file] = $name;
        }
        $documents = json_decode(
            strtr($serialized, $map),
            true,
            64,
            JSON_THROW_ON_ERROR,
        );
        $db->beginTransaction();
        $keys = [];
        foreach ($documents as $entry) {
            $key = "saved-" . bin2hex(random_bytes(12));
            $entry["document"]["pageKey"] = $key;
            $db->prepare(
                "INSERT INTO saved_templates(page_key,label,source_key) VALUES (?,?,?)",
            )->execute([
                $key,
                ($entry["label"] ?: "템플릿") . " (불러옴)",
                $entry["source"],
            ]);
            $db->prepare(
                "INSERT INTO pages(page_key,document_json) VALUES (?,?)",
            )->execute([
                $key,
                json_encode(
                    $entry["document"],
                    JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR,
                ),
            ]);
            $keys[] = $key;
        }
        $db->commit();
        return $keys;
    } catch (Throwable $error) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        foreach ($created as $file) {
            unlink($file);
        }
        throw $error;
    } finally {
        $zip->close();
    }
}
