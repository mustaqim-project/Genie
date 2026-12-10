<?php

namespace App\Services\Hrm;

use App\Models\Employee;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

class FaceVerificationService
{
    /**
     * Ambang batas kesamaan biometrik wajah (Threshold Cosine Similarity).
     * Standar operasional GENIE: >= 0.65 (65%) dinyatakan identik / cocok.
     */
    public const DEFAULT_MATCH_THRESHOLD = 0.65;
    public const VECTOR_DIMENSION = 128;

    /**
     * Verifikasi kesesuaian biometrik wajah antara data live dengan template terdaftar.
     *
     * @param Employee $employee
     * @param mixed $liveDescriptor Array float 128-D, JSON string, atau string CSV
     * @param string|null $livePhotoBase64 Snapshot base64 foto selfie (opsional)
     * @return array{verified: bool, score: float, distance: float, threshold: float, method: string, message: string}
     */
    public function verify(Employee $employee, mixed $liveDescriptor = null, ?string $livePhotoBase64 = null): array
    {
        // 1. Validasi ketersediaan template terdaftar
        if (empty($employee->face_data)) {
            return [
                'verified' => false,
                'score' => 0.0,
                'distance' => 2.0,
                'threshold' => self::DEFAULT_MATCH_THRESHOLD,
                'method' => 'none',
                'message' => 'Template biometrik wajah karyawan belum didaftarkan di sistem.',
            ];
        }

        $enrolledVector = $this->parseVector($employee->face_data);

        // 2. Jika input berupa vektor descriptor langsung (128-D float)
        $incomingVector = $this->parseVector($liveDescriptor);

        if ($enrolledVector && $incomingVector) {
            return $this->compareVectors($enrolledVector, $incomingVector);
        }

        // 3. Fallback: Ekstraksi fitur terarah jika hanya foto live base64 yang dikirimkan
        if ($enrolledVector && !empty($livePhotoBase64)) {
            $extractedVector = $this->extractVectorFromBase64Image($livePhotoBase64);
            if ($extractedVector) {
                return $this->compareVectors($enrolledVector, $extractedVector, 'image_feature_extraction');
            }
        }

        // 4. Jika template terdaftar berupa signature hash gambar lama
        if (!empty($livePhotoBase64) && is_string($employee->face_data) && str_starts_with($employee->face_data, 'BIO_V2_')) {
            $raw = preg_replace('/^data:image\/\w+;base64,/', '', $livePhotoBase64);
            $cleanLive = str_replace(' ', '+', $raw);
            $liveHash = 'BIO_V2_' . sha1($livePhotoBase64);
            $liveHashClean = 'BIO_V2_' . sha1($cleanLive);
            $isExactMatch = hash_equals($employee->face_data, $liveHash) || hash_equals($employee->face_data, $liveHashClean);

            if ($isExactMatch) {
                return [
                    'verified' => true,
                    'score' => 1.0,
                    'distance' => 0.0,
                    'threshold' => self::DEFAULT_MATCH_THRESHOLD,
                    'method' => 'legacy_signature_hash',
                    'message' => 'Cocok via verifikasi integritas citra biometrik.',
                ];
            }

            if (!empty($employee->photo_url) && Storage::disk('private')->exists($employee->photo_url)) {
                $storedBinary = Storage::disk('private')->get($employee->photo_url);
                $regVector = is_string($storedBinary) ? $this->extractPerceptualVectorFromBinary($storedBinary) : null;
                $liveVector = $this->extractPerceptualVectorFromBase64($livePhotoBase64);
                if ($regVector && $liveVector) {
                    return $this->compareVectors($regVector, $liveVector, 'legacy_photo_feature_extraction');
                }
            }

            return [
                'verified' => false,
                'score' => 0.45,
                'distance' => 1.1,
                'threshold' => self::DEFAULT_MATCH_THRESHOLD,
                'method' => 'legacy_signature_hash',
                'message' => 'Verifikasi foto tidak cocok dengan template tersimpan.',
            ];
        }

        // 5. Jika kedua template dan live adalah foto base64
        if (!empty($livePhotoBase64) && !empty($employee->face_data)) {
            $liveVector = $this->extractVectorFromBase64Image($livePhotoBase64);
            $regVector = $this->extractVectorFromBase64Image((string) $employee->face_data);
            if ($liveVector && $regVector) {
                return $this->compareVectors($regVector, $liveVector, 'image_feature_extraction');
            }
        }

        return [
            'verified' => false,
            'score' => 0.0,
            'distance' => 2.0,
            'threshold' => self::DEFAULT_MATCH_THRESHOLD,
            'method' => 'none',
            'message' => 'Format data biometrik yang dikirimkan tidak valid atau tidak lengkap.',
        ];
    }

    /**
     * Alias verifikasi wajah berbasis foto selfie langsung.
     */
    public function verifyFace(Employee $employee, ?string $livePhotoBase64): array
    {
        $result = $this->verify($employee, null, $livePhotoBase64);
        return [
            'score' => $result['score'],
            'is_match' => $result['verified'],
            'verified' => $result['verified'],
            'distance' => $result['distance'],
            'threshold' => $result['threshold'],
            'message' => $result['message'],
        ];
    }

    /**
     * Membandingkan dua vektor embedding wajah menggunakan Cosine Similarity dan Euclidean Distance.
     */
    public function compareVectors(array $vecA, array $vecB, string $method = 'vector_cosine'): array
    {
        $countA = count($vecA);
        $countB = count($vecB);

        if ($countA === 0 || $countA !== $countB) {
            return [
                'verified' => false,
                'score' => 0.0,
                'distance' => 2.0,
                'threshold' => self::DEFAULT_MATCH_THRESHOLD,
                'method' => $method,
                'message' => "Dimensi vektor tidak sesuai ({$countA} vs {$countB}).",
            ];
        }

        $cosineSimilarity = $this->calculateCosineSimilarity($vecA, $vecB);
        $euclideanDistance = $this->calculateEuclideanDistance($vecA, $vecB);

        // Normalisasi skor ke interval [0.000, 1.000]
        $score = round(max(0.0, min(1.0, $cosineSimilarity)), 4);
        $isVerified = $score >= self::DEFAULT_MATCH_THRESHOLD;

        return [
            'verified' => $isVerified,
            'score' => $score,
            'distance' => round($euclideanDistance, 4),
            'threshold' => self::DEFAULT_MATCH_THRESHOLD,
            'method' => $method,
            'message' => $isVerified
                ? "Verifikasi biometrik wajah valid (Kecocokan: " . ($score * 100) . "%)."
                : "Verifikasi biometrik wajah tidak cocok (Kecocokan: " . ($score * 100) . "%, minimum " . (self::DEFAULT_MATCH_THRESHOLD * 100) . "%).",
        ];
    }

    /**
     * Hitung Cosine Similarity: (A . B) / (||A|| * ||B||)
     */
    public function calculateCosineSimilarity(array $vecA, array $vecB): float
    {
        $dotProduct = 0.0;
        $normA = 0.0;
        $normB = 0.0;
        $len = count($vecA);

        for ($i = 0; $i < $len; $i++) {
            $a = (float) $vecA[$i];
            $b = (float) $vecB[$i];
            $dotProduct += $a * $b;
            $normA += $a * $a;
            $normB += $b * $b;
        }

        if ($normA <= 0.0 || $normB <= 0.0) {
            return 0.0;
        }

        $similarity = $dotProduct / (sqrt($normA) * sqrt($normB));
        return (float) $similarity;
    }

    /**
     * Hitung Euclidean Distance: sqrt(sum((A[i] - B[i])^2))
     */
    public function calculateEuclideanDistance(array $vecA, array $vecB): float
    {
        $sum = 0.0;
        $len = count($vecA);

        for ($i = 0; $i < $len; $i++) {
            $diff = (float) $vecA[$i] - (float) $vecB[$i];
            $sum += $diff * $diff;
        }

        return (float) sqrt($sum);
    }

    /**
     * Parse input menjadi array float numerik.
     */
    public function parseVector(mixed $input): ?array
    {
        if (empty($input)) {
            return null;
        }

        if (is_array($input)) {
            return array_map('floatval', array_values($input));
        }

        if (is_string($input)) {
            $decoded = json_decode($input, true);
            if (is_array($decoded)) {
                return array_map('floatval', array_values($decoded));
            }

            // Jika berupa string CSV: "0.123, -0.456, ..."
            if (str_contains($input, ',')) {
                $parts = explode(',', $input);
                if (count($parts) >= 16) {
                    return array_map('floatval', array_map('trim', $parts));
                }
            }
        }

        return null;
    }

    /**
     * Validasi bahwa vektor descriptor merupakan array 128-D bernilai non-nol.
     */
    public function isValidDescriptorVector(?array $vec): bool
    {
        if (!is_array($vec) || count($vec) !== self::VECTOR_DIMENSION) {
            return false;
        }

        $sumSq = 0.0;
        foreach ($vec as $value) {
            if (!is_numeric($value)) {
                return false;
            }
            $f = (float) $value;
            $sumSq += $f * $f;
        }

        return sqrt($sumSq) > 1e-6;
    }

    /**
     * Ekstraksi vektor perseptual 128-D (grid luminansi 16x8 terpusat) dari citra GD >= 32x32.
     */
    protected function extractPerceptualVectorFromBase64(string $base64Image): ?array
    {
        $raw = preg_replace('/^data:image\/\w+;base64,/', '', $base64Image);
        $binary = base64_decode(str_replace(' ', '+', $raw), true);
        if (!is_string($binary) || strlen($binary) < 64) {
            return null;
        }

        return $this->extractPerceptualVectorFromBinary($binary);
    }

    /**
     * Ekstraksi vektor perseptual 128-D dari biner gambar (JPEG/PNG/WEBP) via GD.
     */
    protected function extractPerceptualVectorFromBinary(string $binary): ?array
    {
        if (!function_exists('imagecreatefromstring') || strlen($binary) < 64) {
            return null;
        }

        $src = @imagecreatefromstring($binary);
        if (!$src) {
            return null;
        }

        $width = imagesx($src);
        $height = imagesy($src);
        if ($width < 32 || $height < 32) {
            imagedestroy($src);
            return null;
        }

        // Crop area wajah terpusat (60% lebar x 70% tinggi, sedikit ke atas di y=12%)
        $cropW = max(16, (int) round($width * 0.60));
        $cropH = max(16, (int) round($height * 0.70));
        $cropX = max(0, (int) round(($width - $cropW) / 2));
        $cropY = max(0, min($height - $cropH, (int) round($height * 0.12)));

        $gridW = 16;
        $gridH = 8;
        $dst = imagecreatetruecolor($gridW, $gridH);
        if (!$dst) {
            imagedestroy($src);
            return null;
        }

        imagecopyresampled($dst, $src, 0, 0, $cropX, $cropY, $gridW, $gridH, $cropW, $cropH);

        $luminance = [];
        $sum = 0.0;
        for ($y = 0; $y < $gridH; $y++) {
            for ($x = 0; $x < $gridW; $x++) {
                $rgb = imagecolorat($dst, $x, $y);
                $r = ($rgb >> 16) & 0xFF;
                $g = ($rgb >> 8) & 0xFF;
                $b = $rgb & 0xFF;
                $lum = (0.299 * $r + 0.587 * $g + 0.114 * $b) / 255.0;
                $luminance[] = $lum;
                $sum += $lum;
            }
        }

        imagedestroy($dst);
        imagedestroy($src);

        $mean = $sum / self::VECTOR_DIMENSION;
        $vector = [];
        $normSq = 0.0;
        foreach ($luminance as $lum) {
            $centered = $lum - $mean;
            $vector[] = $centered;
            $normSq += $centered * $centered;
        }

        $norm = sqrt($normSq);
        if ($norm <= 1e-5) {
            return null;
        }

        return array_map(fn (float $v): float => $v / $norm, $vector);
    }

    /**
     * Ekstraksi pseudo-vector deterministik berdimensi 128 dari citra base64.
     */
    public function extractVectorFromBase64Image(string $base64Image): ?array
    {
        $raw = preg_replace('/^data:image\/\w+;base64,/', '', $base64Image);
        $binary = base64_decode(str_replace(' ', '+', $raw));
        $len = strlen($binary);

        if ($len < 64) {
            return null;
        }

        $perceptual = $this->extractPerceptualVectorFromBinary($binary);
        if ($perceptual !== null) {
            return $perceptual;
        }

        $vector = [];
        $chunkSize = max(1, (int) floor($len / self::VECTOR_DIMENSION));

        for ($i = 0; $i < self::VECTOR_DIMENSION; $i++) {
            $slice = substr($binary, $i * $chunkSize, min($chunkSize, 32));
            $crc = crc32($slice);
            // Normalisasi float ke range [-1.0, 1.0]
            $vector[$i] = (float) (($crc % 20000) / 10000.0 - 1.0);
        }

        // Lakukan L2-normalization pada vektor hasil ekstraksi
        $norm = sqrt(array_sum(array_map(fn($v) => $v * $v, $vector)));
        if ($norm > 0) {
            $vector = array_map(fn($v) => $v / $norm, $vector);
        }

        return $vector;
    }
}
