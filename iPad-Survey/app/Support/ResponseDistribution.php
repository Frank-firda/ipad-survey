<?php

namespace App\Support;

use App\Models\IpadInstance;
use App\Models\Response;
use Illuminate\Support\Carbon;

class ResponseDistribution
{
    /**
     * @var array<string, string>
     */
    private const LABEL_COLORS = [
        'zeer ontevreden' => '#ffcd00',
        'very bad' => '#ffcd00',
        'zeer slecht' => '#ffcd00',
        'not helpful' => '#ffcd00',
        'ontevreden' => '#95cdea',
        'unsatisfied' => '#95cdea',
        'slecht' => '#95cdea',
        'bad' => '#95cdea',
        'neutraal' => '#dee8e1',
        'neutral' => '#dee8e1',
        'average' => '#dee8e1',
        'tevreden' => '#bccec2',
        'satisfied' => '#bccec2',
        'goed' => '#bccec2',
        'good' => '#bccec2',
        'helpful' => '#bccec2',
        'zeer tevreden' => '#3a5757',
        'zeer goed' => '#3a5757',
        'very good' => '#3a5757',
        'excellent' => '#3a5757',
        'very helpful' => '#3a5757',
    ];

    /**
     * @var list<string>
     */
    private const FALLBACK_COLORS = ['#ffcd00', '#95cdea', '#bccec2', '#3a5757', '#6d8582', '#dee8e1'];

    /**
     * @return list<array{workshop: string, total: int, slices: list<array{label: string, count: int, percent: int, color: string}>}>
     */
    public function forInstance(int $instanceId, ?string $from = null, ?string $to = null): array
    {
        $instance = IpadInstance::query()
            ->with(['workshopOptions', 'answerOptions'])
            ->findOrFail($instanceId);

        $counts = Response::query()
            ->where('ipad_instance_id', $instanceId)
            ->when($from, fn ($query) => $query->where('created_at', '>=', Carbon::parse($from)->startOfMinute()))
            ->when($to, fn ($query) => $query->where('created_at', '<=', Carbon::parse($to)->endOfMinute()))
            ->selectRaw('workshop_option_id, answer_option_id, count(*) as aggregate')
            ->groupBy('workshop_option_id', 'answer_option_id')
            ->get()
            ->groupBy('workshop_option_id');

        $answerOptions = $instance->answerOptions->values();

        return $instance->workshopOptions->map(function ($workshop) use ($counts, $answerOptions) {
            $workshopCounts = $counts->get($workshop->id, collect())->keyBy('answer_option_id');
            $raw = $answerOptions->map(
                fn ($option) => (int) ($workshopCounts->get($option->id)->aggregate ?? 0),
            )->all();
            $percents = $this->percents($raw);

            $slices = $answerOptions->map(function ($option, int $index) use ($raw, $percents) {
                return [
                    'label' => $option->text,
                    'count' => $raw[$index],
                    'percent' => $percents[$index],
                    'color' => self::LABEL_COLORS[mb_strtolower($option->text)] ?? self::FALLBACK_COLORS[$index % count(self::FALLBACK_COLORS)],
                ];
            })->all();

            return [
                'workshop' => $workshop->text,
                'total' => array_sum($raw),
                'slices' => $slices,
            ];
        })->all();
    }

    /**
     * @param  list<int>  $counts
     * @return list<int>
     */
    private function percents(array $counts): array
    {
        $total = array_sum($counts);

        if ($total === 0) {
            return array_fill(0, count($counts), 0);
        }

        $floors = [];
        $fractions = [];

        foreach ($counts as $index => $count) {
            $exact = ($count * 100) / $total;
            $floors[$index] = (int) floor($exact);
            $fractions[$index] = $exact - $floors[$index];
        }

        $remainder = 100 - array_sum($floors);
        arsort($fractions);

        foreach (array_keys($fractions) as $index) {
            if ($remainder <= 0) {
                break;
            }

            $floors[$index]++;
            $remainder--;
        }

        ksort($floors);

        return array_values($floors);
    }
}
