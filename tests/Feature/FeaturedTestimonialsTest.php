<?php

use App\Models\Admin\Admin;
use App\Models\Recipient\OperatorFeedback;
use App\Models\Recipient\Recipient;
use App\Models\Recipient\SystemFeedback;

function testimonialsAdmin(): Admin
{
    return Admin::create([
        'first_name' => 'Testimonial',
        'last_name' => 'Admin',
        'email' => 'testimonials-admin@example.com',
        'password' => 'password',
    ]);
}

test('admin can select rated feedback to display on the public testimonials', function () {
    $admin = testimonialsAdmin();
    $recipient = Recipient::factory()->student()->create();
    $systemFeedback = SystemFeedback::create([
        'recipient_id' => $recipient->id,
        'rating' => 5,
        'comment' => 'Campus alerts arrive right away.',
    ]);
    $operatorFeedback = OperatorFeedback::create([
        'recipient_id' => $recipient->id,
        'rating' => 4,
        'comment' => 'The response team follows through on reports.',
    ]);

    $this->getJson('/api/public/testimonials')
        ->assertOk()
        ->assertJsonCount(0, 'data');

    $this->actingAs($admin, 'admin')
        ->patchJson("/api/admin/feedback/system/{$systemFeedback->id}/feature")
        ->assertOk()
        ->assertJsonPath('message', 'Feedback added to testimonials.')
        ->assertJsonPath('data.isFeatured', true);

    $this->actingAs($admin, 'admin')
        ->patchJson("/api/admin/feedback/operator/{$operatorFeedback->id}/feature")
        ->assertOk()
        ->assertJsonPath('data.isFeatured', true);

    $this->getJson('/api/public/testimonials')
        ->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonFragment([
            'type' => 'system',
            'rating' => 5,
            'comment' => 'Campus alerts arrive right away.',
            'role' => 'student',
        ])
        ->assertJsonFragment([
            'type' => 'operator',
            'rating' => 4,
            'comment' => 'The response team follows through on reports.',
            'role' => 'student',
        ]);

    $this->actingAs($admin, 'admin')
        ->patchJson("/api/admin/feedback/system/{$systemFeedback->id}/feature")
        ->assertOk()
        ->assertJsonPath('message', 'Feedback removed from testimonials.')
        ->assertJsonPath('data.isFeatured', false);

    $this->getJson('/api/public/testimonials')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.type', 'operator');
});

test('admin feedback list includes the featured state', function () {
    $admin = testimonialsAdmin();
    $recipient = Recipient::factory()->faculty()->create();
    SystemFeedback::create([
        'recipient_id' => $recipient->id,
        'rating' => 5,
        'comment' => 'Easy to use.',
        'is_featured' => true,
    ]);

    $this->actingAs($admin, 'admin')
        ->getJson('/api/admin/feedback?type=system')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.isFeatured', true);
});

test('feedback without a star rating or comment cannot be featured', function () {
    $admin = testimonialsAdmin();
    $recipient = Recipient::factory()->staff()->create();
    $feedback = OperatorFeedback::create([
        'recipient_id' => $recipient->id,
        'rating' => 5,
        'comment' => null,
    ]);

    $this->actingAs($admin, 'admin')
        ->patchJson("/api/admin/feedback/operator/{$feedback->id}/feature")
        ->assertStatus(422);

    $this->actingAs($admin, 'admin')
        ->patchJson('/api/admin/feedback/alert/1/feature')
        ->assertStatus(422);

    $this->getJson('/api/public/testimonials')
        ->assertOk()
        ->assertJsonCount(0, 'data');
});
