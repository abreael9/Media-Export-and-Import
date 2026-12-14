<?php
/*
 * MediaHub Cloudinary storage helper.
 * Uses Cloudinary's signed Upload API through PHP cURL (no Composer package required).
 * Videos larger than 100 MB are sent using Cloudinary's manual chunked upload API.
 */

require_once __DIR__ . "/cloudinary_config.php";

function cloudinary_is_configured() {
    return defined("CLOUDINARY_CLOUD_NAME") &&
        defined("CLOUDINARY_API_KEY") &&
        defined("CLOUDINARY_API_SECRET") &&
        CLOUDINARY_CLOUD_NAME !== "YOUR_CLOUD_NAME" &&
        CLOUDINARY_API_KEY !== "YOUR_API_KEY" &&
        CLOUDINARY_API_SECRET !== "YOUR_API_SECRET" &&
        CLOUDINARY_CLOUD_NAME !== "" &&
        CLOUDINARY_API_KEY !== "" &&
        CLOUDINARY_API_SECRET !== "";
}

function cloudinary_signature(array $parameters) {
    ksort($parameters);
    $parts = [];
    foreach ($parameters as $key => $value) {
        if ($value !== null && $value !== "") {
            $parts[] = $key . "=" . $value;
        }
    }
    return sha1(implode("&", $parts) . CLOUDINARY_API_SECRET);
}

function cloudinary_api_request($resourceType, $action, array $postFields, array $headers = []) {
    if (!extension_loaded("curl")) {
        throw new Exception("PHP cURL extension is not enabled. Enable extension=curl in php.ini.");
    }

    $url = "https://api.cloudinary.com/v1_1/" .
        rawurlencode(CLOUDINARY_CLOUD_NAME) . "/" .
        rawurlencode($resourceType) . "/" . $action;

    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => $postFields,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 30,
        CURLOPT_TIMEOUT => 0,
        CURLOPT_HTTPHEADER => $headers
    ]);

    $response = curl_exec($ch);
    $curlError = curl_error($ch);
    $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($response === false) {
        throw new Exception("Cloudinary connection failed: " . $curlError);
    }

    $decoded = json_decode($response, true);
    if ($httpCode < 200 || $httpCode >= 300 || !is_array($decoded) || isset($decoded["error"])) {
        $message = is_array($decoded) && isset($decoded["error"]["message"])
            ? $decoded["error"]["message"]
            : "Cloudinary returned HTTP " . $httpCode . ".";
        throw new Exception("Cloudinary upload error: " . $message);
    }

    return $decoded;
}

function cloudinary_upload_file($localFilePath, $originalName, $folderName = "mediahub") {
    if (!cloudinary_is_configured()) {
        throw new Exception("Cloudinary is not configured. Add your Cloud Name, API Key, and API Secret in cloudinary_config.php.");
    }
    if (!extension_loaded("curl") || !class_exists("CURLFile")) {
        throw new Exception("PHP cURL is not enabled. Enable extension=curl in php.ini and restart Apache.");
    }

    if (!is_file($localFilePath) || !is_readable($localFilePath)) {
        throw new Exception("The temporary upload file could not be read.");
    }

    $totalSize = filesize($localFilePath);
    if ($totalSize === false || $totalSize <= 0) {
        throw new Exception("The selected file is empty or could not be measured.");
    }

    $extension = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
    $safeBase = preg_replace('/[^a-zA-Z0-9_-]/', '_', pathinfo($originalName, PATHINFO_FILENAME));
    $publicId = trim($folderName, "_") . "_" . ($safeBase ?: "media") . "_" . bin2hex(random_bytes(8));
    $timestamp = time();

    $signedParams = [
        "public_id" => $publicId,
        "timestamp" => $timestamp,
        "overwrite" => "false"
    ];

    $baseFields = [
        "api_key" => CLOUDINARY_API_KEY,
        "timestamp" => $timestamp,
        "public_id" => $publicId,
        "overwrite" => "false",
        "signature" => cloudinary_signature($signedParams)
    ];

    $resourceType = "video";
    $endpoint = "https://api.cloudinary.com/v1_1/" .
        rawurlencode(CLOUDINARY_CLOUD_NAME) . "/" . $resourceType . "/upload";

    // Cloudinary requires chunked API uploads for files larger than 100 MB.
    $chunkSize = 20 * 1024 * 1024;
    $useChunks = $totalSize > (100 * 1024 * 1024);

    if (!$useChunks) {
        $mime = function_exists("mime_content_type") ? mime_content_type($localFilePath) : "video/mp4";
        $fields = $baseFields;
        $fields["file"] = new CURLFile($localFilePath, $mime ?: "video/mp4", basename($originalName));
        return cloudinary_api_request("video", "upload", $fields);
    }

    $uploadId = bin2hex(random_bytes(16));
    $handle = fopen($localFilePath, "rb");
    if (!$handle) {
        throw new Exception("Could not open the uploaded video for Cloudinary transfer.");
    }

    $start = 0;
    $finalResponse = null;

    try {
        while ($start < $totalSize) {
            $bytesToRead = min($chunkSize, $totalSize - $start);
            $chunkData = "";
            while (strlen($chunkData) < $bytesToRead && !feof($handle)) {
                $piece = fread($handle, min(1024 * 1024, $bytesToRead - strlen($chunkData)));
                if ($piece === false || $piece === "") {
                    break;
                }
                $chunkData .= $piece;
            }

            if (strlen($chunkData) !== $bytesToRead) {
                throw new Exception("Could not read all parts of the video for Cloudinary upload.");
            }

            $tempChunk = tempnam(sys_get_temp_dir(), "mhcloud_");
            if ($tempChunk === false || file_put_contents($tempChunk, $chunkData) === false) {
                throw new Exception("Could not prepare a temporary Cloudinary upload part.");
            }

            $mime = function_exists("mime_content_type") ? mime_content_type($tempChunk) : "video/mp4";
            $fields = $baseFields;
            $fields["file"] = new CURLFile($tempChunk, $mime ?: "video/mp4", basename($originalName));
            $end = $start + $bytesToRead - 1;
            $headers = [
                "X-Unique-Upload-Id: " . $uploadId,
                "Content-Range: bytes " . $start . "-" . $end . "/" . $totalSize
            ];

            try {
                $finalResponse = cloudinary_api_request("video", "upload", $fields, $headers);
            } finally {
                @unlink($tempChunk);
            }

            $start = $end + 1;
        }
    } finally {
        fclose($handle);
    }

    if (!is_array($finalResponse) || empty($finalResponse["secure_url"]) || empty($finalResponse["public_id"])) {
        throw new Exception("Cloudinary did not return a completed upload response.");
    }

    return $finalResponse;
}

function cloudinary_delete_video($publicId) {
    if (!$publicId || !cloudinary_is_configured()) {
        return false;
    }

    $timestamp = time();
    $params = [
        "invalidate" => "true",
        "public_id" => $publicId,
        "timestamp" => $timestamp
    ];

    $fields = [
        "public_id" => $publicId,
        "timestamp" => $timestamp,
        "invalidate" => "true",
        "api_key" => CLOUDINARY_API_KEY,
        "signature" => cloudinary_signature($params)
    ];

    $result = cloudinary_api_request("video", "destroy", $fields);
    return isset($result["result"]) && $result["result"] === "ok";
}
