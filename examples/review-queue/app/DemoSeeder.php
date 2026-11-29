<?php

declare(strict_types=1);

namespace ReviewQueue;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

final class DemoSeeder extends Seeder
{
    public function run(): void
    {
        abort_unless(app()->environment('local', 'testing'), 403);

        $reviewer = Operator::firstOrCreate(['email' => 'operator@review.test'], [
            'name' => 'Example Operator',
            'team' => 'Operations',
            'password' => Hash::make('review-queue-demo'),
        ]);

        $supervisor = Operator::firstOrCreate(['email' => 'supervisor@review.test'], [
            'name' => 'Example Supervisor',
            'team' => 'Compliance',
            'password' => Hash::make('review-queue-demo'),
            'supervisor' => true,
        ]);

        Operator::firstOrCreate(['email' => 'developer@review.test'], [
            'name' => 'Example Developer',
            'team' => 'Operations',
            'password' => Hash::make('review-queue-demo'),
            'can_review_capability_proposals' => true,
        ]);

        foreach ([
            [$reviewer, 'Supplier onboarding', 'open', 'Verify the onboarding checklist.'],
            [$reviewer, 'Invoice discrepancy', 'open', 'Compare the invoice with the purchase order.'],
            [$reviewer, 'Policy acknowledgment', 'closed', 'The acknowledgment has been verified.'],
            [$supervisor, 'Contract renewal', 'open', 'Review the renewal terms.'],
        ] as [$operator, $title, $status, $summary]) {
            Review::firstOrCreate(['operator_id' => $operator->getKey(), 'title' => $title], [
                'status' => $status,
                'summary' => $summary,
                'internal_note' => 'Supervisor-only review note.',
            ]);
        }
    }
}
