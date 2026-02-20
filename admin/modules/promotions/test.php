<?php
$prompt = "motorcycle parts sale banner";
$encodedPrompt = urlencode($prompt);
$imageUrl = "https://image.pollinations.ai/prompt/{$encodedPrompt}?width=512&height=512&nologo=true";

echo "Testing URL: $imageUrl<br><br>";

$ch = curl_init($imageUrl);
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
curl_setopt($ch, CURLOPT_TIMEOUT, 60);
curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);

$imageData = curl_exec($ch);
$curlError = curl_error($ch);
$httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);

echo "HTTP Code: $httpCode<br>";
echo "cURL Error: $curlError<br>";
echo "Data Size: " . strlen($imageData) . " bytes<br>";

if ($httpCode == 200 && strlen($imageData) > 1000) {
    echo "<br><img src='data:image/png;base64," . base64_encode($imageData) . "' style='max-width:300px'>";
}