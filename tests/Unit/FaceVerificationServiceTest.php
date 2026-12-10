<?php

namespace Tests\Unit;

use App\Models\Employee;
use App\Services\Hrm\FaceVerificationService;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class FaceVerificationServiceTest extends TestCase
{
    protected FaceVerificationService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = new FaceVerificationService();
    }

    public function test_identical_vectors_produce_perfect_cosine_similarity(): void
    {
        $vector = array_fill(0, 128, 0.088);
        $score = $this->service->calculateCosineSimilarity($vector, $vector);
        $this->assertEqualsWithDelta(1.0, $score, 0.0001);

        $result = $this->service->compareVectors($vector, $vector);
        $this->assertTrue($result['verified']);
        $this->assertEquals(1.0, $result['score']);
        $this->assertEquals(0.0, $result['distance']);
    }

    public function test_orthogonal_vectors_produce_zero_cosine_similarity(): void
    {
        $vecA = array_fill(0, 128, 0.0);
        $vecA[0] = 1.0;

        $vecB = array_fill(0, 128, 0.0);
        $vecB[1] = 1.0;

        $similarity = $this->service->calculateCosineSimilarity($vecA, $vecB);
        $this->assertEqualsWithDelta(0.0, $similarity, 0.0001);

        $result = $this->service->compareVectors($vecA, $vecB);
        $this->assertFalse($result['verified']);
        $this->assertEquals(0.0, $result['score']);
    }

    public function test_dissimilar_vectors_fail_threshold_verification(): void
    {
        $vecA = array_fill(0, 128, 0.5);
        $vecB = array_fill(0, 128, -0.5);

        $result = $this->service->compareVectors($vecA, $vecB);
        $this->assertFalse($result['verified']);
        $this->assertLessThan(FaceVerificationService::DEFAULT_MATCH_THRESHOLD, $result['score']);
    }

    public function test_vector_parsing_supports_array_and_json(): void
    {
        $arrayData = [0.1, 0.2, 0.3];
        $this->assertEquals([0.1, 0.2, 0.3], $this->service->parseVector($arrayData));

        $jsonData = json_encode([0.4, 0.5, 0.6]);
        $this->assertEquals([0.4, 0.5, 0.6], $this->service->parseVector($jsonData));

        $this->assertNull($this->service->parseVector(null));
        $this->assertNull($this->service->parseVector(''));
    }

    public function test_dimension_mismatch_fails_gracefully(): void
    {
        $vec128 = array_fill(0, 128, 0.1);
        $vec64 = array_fill(0, 64, 0.1);

        $result = $this->service->compareVectors($vec128, $vec64);
        $this->assertFalse($result['verified']);
        $this->assertEquals(0.0, $result['score']);
        $this->assertStringContainsString('Dimensi vektor tidak sesuai', $result['message']);
    }

    public function test_zero_vector_handled_safely_without_division_by_zero(): void
    {
        $zeroVec = array_fill(0, 128, 0.0);
        $normalVec = array_fill(0, 128, 0.2);

        $similarity = $this->service->calculateCosineSimilarity($zeroVec, $normalVec);
        $this->assertEquals(0.0, $similarity);

        $result = $this->service->compareVectors($zeroVec, $normalVec);
        $this->assertFalse($result['verified']);
        $this->assertEquals(0.0, $result['score']);
    }

    public function test_is_valid_descriptor_vector_validates_128d_non_zero_vectors(): void
    {
        $valid = array_fill(0, 128, 0.05);
        $this->assertTrue($this->service->isValidDescriptorVector($valid));

        $this->assertFalse($this->service->isValidDescriptorVector(null));
        $this->assertFalse($this->service->isValidDescriptorVector([]));
        $this->assertFalse($this->service->isValidDescriptorVector(array_fill(0, 64, 0.05)));
        $this->assertFalse($this->service->isValidDescriptorVector(array_fill(0, 128, 0.0)));
    }

    public function test_perceptual_gd_vector_matches_similar_images_and_rejects_different_patterns(): void
    {
        if (!function_exists('imagecreatetruecolor')) {
            $this->markTestSkipped('PHP GD extension is not available.');
        }

        $makePortrait = function (int $shiftX, int $brightnessDelta, bool $inverted = false): string {
            $img = imagecreatetruecolor(120, 90);
            $bg = imagecolorallocate($img, $inverted ? 30 : 210, $inverted ? 30 : 210, $inverted ? 30 : 210);
            imagefill($img, 0, 0, $bg);

            $skin = imagecolorallocate($img, max(0, min(255, ($inverted ? 220 : 140) + $brightnessDelta)), 110, 90);
            imagefilledellipse($img, 60 + $shiftX, 42, 46, 56, $skin);

            $eye = imagecolorallocate($img, $inverted ? 245 : 20, $inverted ? 245 : 20, $inverted ? 245 : 20);
            imagefilledellipse($img, 50 + $shiftX, 34, 8, 6, $eye);
            imagefilledellipse($img, 70 + $shiftX, 34, 8, 6, $eye);

            ob_start();
            imagejpeg($img, null, 85);
            $bytes = ob_get_clean();
            imagedestroy($img);

            return 'data:image/jpeg;base64,' . base64_encode($bytes);
        };

        $regImg = $makePortrait(0, 0, false);
        $similarImg = $makePortrait(2, 12, false);
        $differentImg = $makePortrait(0, 0, true);

        $vecReg = $this->service->extractVectorFromBase64Image($regImg);
        $vecSim = $this->service->extractVectorFromBase64Image($similarImg);
        $vecDiff = $this->service->extractVectorFromBase64Image($differentImg);

        $this->assertCount(128, $vecReg);
        $this->assertCount(128, $vecSim);
        $this->assertCount(128, $vecDiff);

        $simResult = $this->service->compareVectors($vecReg, $vecSim);
        $this->assertTrue($simResult['verified']);
        $this->assertGreaterThanOrEqual(FaceVerificationService::DEFAULT_MATCH_THRESHOLD, $simResult['score']);

        $diffResult = $this->service->compareVectors($vecReg, $vecDiff);
        $this->assertFalse($diffResult['verified']);
        $this->assertLessThan(FaceVerificationService::DEFAULT_MATCH_THRESHOLD, $diffResult['score']);
    }

    public function test_legacy_bio_v2_falls_back_to_private_photo_perceptual_comparison(): void
    {
        if (!function_exists('imagecreatetruecolor')) {
            $this->markTestSkipped('PHP GD extension is not available.');
        }

        Storage::fake('private');

        $makeJpegBytes = function (int $shiftX): string {
            $img = imagecreatetruecolor(120, 90);
            $bg = imagecolorallocate($img, 220, 220, 220);
            imagefill($img, 0, 0, $bg);
            $face = imagecolorallocate($img, 120, 90, 80);
            imagefilledellipse($img, 60 + $shiftX, 42, 48, 56, $face);
            $dark = imagecolorallocate($img, 20, 20, 20);
            imagefilledellipse($img, 50 + $shiftX, 34, 8, 6, $dark);
            imagefilledellipse($img, 70 + $shiftX, 34, 8, 6, $dark);
            ob_start();
            imagejpeg($img, null, 85);
            $bytes = ob_get_clean();
            imagedestroy($img);
            return $bytes;
        };

        $regBytes = $makeJpegBytes(0);
        $liveBytes = $makeJpegBytes(1);

        Storage::disk('private')->put('biometrics/face_legacy_test.jpg', $regBytes);

        $employee = new Employee([
            'face_data' => 'BIO_V2_' . sha1('data:image/jpeg;base64,' . base64_encode($regBytes)),
            'photo_url' => 'biometrics/face_legacy_test.jpg',
        ]);

        // Exact hash still returns 1.0
        $exactResult = $this->service->verify($employee, null, 'data:image/jpeg;base64,' . base64_encode($regBytes));
        $this->assertTrue($exactResult['verified']);
        $this->assertEquals(1.0, $exactResult['score']);
        $this->assertEquals('legacy_signature_hash', $exactResult['method']);

        // Slightly shifted live JPEG still matches via perceptual GD comparison
        $liveResult = $this->service->verify($employee, null, 'data:image/jpeg;base64,' . base64_encode($liveBytes));
        $this->assertTrue($liveResult['verified']);
        $this->assertEquals('legacy_photo_feature_extraction', $liveResult['method']);
        $this->assertGreaterThanOrEqual(FaceVerificationService::DEFAULT_MATCH_THRESHOLD, $liveResult['score']);
    }

    public function test_threshold_65_percent_boundary_passes_at_68_and_fails_at_60(): void
    {
        // Construct unit vector along axis 0, and two vectors with cosine similarity 0.68 and 0.60
        $vecRef = array_fill(0, 128, 0.0);
        $vecRef[0] = 1.0;

        $vecPass = array_fill(0, 128, 0.0);
        $vecPass[0] = 0.68;
        $vecPass[1] = sqrt(1.0 - 0.68 * 0.68);

        $passRes = $this->service->compareVectors($vecRef, $vecPass);
        $this->assertEquals(0.65, $passRes['threshold']);
        $this->assertEqualsWithDelta(0.68, $passRes['score'], 0.001);
        $this->assertTrue($passRes['verified']);

        $vecFail = array_fill(0, 128, 0.0);
        $vecFail[0] = 0.60;
        $vecFail[1] = sqrt(1.0 - 0.60 * 0.60);

        $failRes = $this->service->compareVectors($vecRef, $vecFail);
        $this->assertEquals(0.65, $failRes['threshold']);
        $this->assertEqualsWithDelta(0.60, $failRes['score'], 0.001);
        $this->assertFalse($failRes['verified']);
    }
}
