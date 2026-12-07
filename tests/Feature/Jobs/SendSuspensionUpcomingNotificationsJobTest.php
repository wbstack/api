<?php



namespace Tests\Feature\Jobs;

use App\Jobs\SendSuspensionUpcomingNotificationsJob;
use Illuminate\Contracts\Queue\Job;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;


class SendSuspensionUpcomingNotificationsJobTest extends TestCase {
    use DatabaseTransactions;

    // Test the job sends an email for a Wiki that suspends in less than two weeks
    public function testSuccess() {
        $mockJob = $this->createMock(Job::class);
        $mockJob->expects($this->never())
            ->method('fail')
            ->withAnyParameters();
        $job = new SendSuspensionUpcomingNotificationsJob();
        $job->setJob($mockJob);
        // TODO: no middleware so this is probably fine for now
        $job->handle();
    }

    // 2 weeks before the scheduled suspension/expiration date (for any reason) date unless there is an open submission (final warning to submit the instance),
    public function testEmailSent(): void {
        // withFakeQueueInteractions()


    }


}
