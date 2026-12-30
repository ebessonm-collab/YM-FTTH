<?php

namespace App\Modules\Correlation;

class SubscriberAggregator
{
    /**
     * @param  list<array{user_id: int, abnormal: bool, simulated: bool}>  $technical
     * @param  list<array{user_id: int, abnormal: bool, simulated: bool}>  $reports
     * @return array<int, SubscriberAggregate>
     */
    public function aggregate(array $technical, array $reports): array
    {
        $buckets = [];

        foreach ($technical as $signal) {
            $bucket = $buckets[$signal['user_id']] ?? new SubscriberAggregate($signal['user_id']);
            $bucket->addTechnical($signal['abnormal'], $signal['simulated']);
            $buckets[$signal['user_id']] = $bucket;
        }

        foreach ($reports as $signal) {
            $bucket = $buckets[$signal['user_id']] ?? new SubscriberAggregate($signal['user_id']);
            $bucket->addReport($signal['abnormal'], $signal['simulated']);
            $buckets[$signal['user_id']] = $bucket;
        }

        ksort($buckets);

        return $buckets;
    }
}
