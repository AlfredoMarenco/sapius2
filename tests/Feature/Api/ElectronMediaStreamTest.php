<?php

use App\Models\Course;
use App\Models\DeviceLicense;
use App\Models\Enrollment;
use App\Models\Lesson;
use App\Models\Media;
use App\Models\Role;
use App\Models\ScheduledCourse;
use App\Models\User;
use App\Support\MobileStreamToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

function createStudentWithEnrolledVideo(string $videoFilename): array
{
    $role = Role::create([
        'name' => 'Alumno',
        'slug' => 'alumno',
        'description' => 'Alumno',
    ]);

    $apiToken = Str::random(40);
    $user = User::create([
        'nombre' => 'Alumno',
        'apellido' => 'Prueba',
        'email' => 'alumno.'.Str::random(6).'@sapius.test',
        'username' => 'alumno_'.Str::random(6),
        'password' => bcrypt('password'),
        'activo' => 'si',
        'is_blocked' => false,
        'strikes' => 0,
    ]);
    if (Schema::hasColumn('users', 'api_token')) {
        $user->api_token = $apiToken;
        $user->save();
    }
    $user->roles()->attach($role->id);

    $mac = 'aa:bb:cc:dd:ee:01';
    DeviceLicense::create([
        'user_id' => $user->id,
        'mac_address' => $mac,
        'platform' => 'android',
        'device_name' => 'Android Test',
        'is_active' => true,
    ]);

    $course = Course::create([
        'titulo' => 'Curso Video Test',
        'activo' => 'si',
    ]);

    $scheduled = ScheduledCourse::create([
        'curso_id' => $course->id,
        'identificador' => 'VID-01',
        'activo' => 'si',
    ]);

    Enrollment::create([
        'user_id' => $user->id,
        'curso_programado_id' => $scheduled->id,
        'aceptado' => 'si',
    ]);

    $lesson = Lesson::create([
        'curso_id' => $course->id,
        'leccion_id' => 1,
        'titulo' => 'Clase con Video',
        'activo' => 'si',
    ]);

    Media::create([
        'leccion_id' => $lesson->id,
        'tipo' => 'video',
        'ruta' => $videoFilename,
        'activo' => 'si',
    ]);

    return [$user, $apiToken, $mac];
}

it('streams legacy mp4 videos from storage/app/public via bearer token and stream token with range support', function () {
    $filename = 'legacy_test_'.Str::random(8).'.mp4';
    $publicDir = storage_path('app/public');
    if (! is_dir($publicDir)) {
        mkdir($publicDir, 0755, true);
    }
    $videoPath = $publicDir.DIRECTORY_SEPARATOR.$filename;
    file_put_contents($videoPath, str_repeat('0123456789abcdef', 256));

    try {
        [$user, $apiToken, $mac] = createStudentWithEnrolledVideo($filename);

        $bearerResponse = $this->withHeaders([
            'Authorization' => 'Bearer '.$apiToken,
            'X-Sapius-MAC' => $mac,
        ])->get('/api/electron/medias/stream/'.$filename);

        $bearerResponse->assertStatus(200);
        expect($bearerResponse->headers->get('Content-Type'))->toContain('video/mp4');

        $streamToken = MobileStreamToken::issue((int) $user->id, $apiToken, $mac)['stream_token'];

        $rangeResponse = $this->withHeaders([
            'Range' => 'bytes=0-1023',
        ])->get('/api/electron/medias/stream/'.$filename.'?st='.urlencode($streamToken));

        $rangeResponse->assertStatus(206);
        expect($rangeResponse->headers->get('Content-Type'))->toContain('video/mp4');
    } finally {
        @unlink($videoPath);
    }
});

it('denies streaming mp4 video when student is not enrolled in that course', function () {
    $filename = 'unauth_test_'.Str::random(8).'.mp4';
    $publicDir = storage_path('app/public');
    if (! is_dir($publicDir)) {
        mkdir($publicDir, 0755, true);
    }
    $videoPath = $publicDir.DIRECTORY_SEPARATOR.$filename;
    file_put_contents($videoPath, str_repeat('a', 512));

    try {
        [$user, $apiToken, $mac] = createStudentWithEnrolledVideo('other_video.mp4');

        $response = $this->withHeaders([
            'Authorization' => 'Bearer '.$apiToken,
            'X-Sapius-MAC' => $mac,
        ])->get('/api/electron/medias/stream/'.$filename);

        $response->assertStatus(403);
    } finally {
        @unlink($videoPath);
    }
});
