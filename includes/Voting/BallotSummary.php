<?php

declare(strict_types=1);

namespace BlackTartan\FanVote\Voting;

defined('ABSPATH') || exit;

/**
 * Groups one voter's ballots by artist: count, nomination flag, newest first on a tie.
 * Hidden artists keep their count but lose their name.
 */
final class BallotSummary
{
    /**
     * @param list<array{artist_id:int,name:string,hidden:bool,review?:bool,is_nomination:bool,created_at:string}> $rows
     * @return list<array{artist_id:int,name:string,votes:int,nominated:bool,hidden:bool,review:bool}>
     */
    public function group(array $rows): array
    {
        /** @var array<int,array{artist_id:int,name:string,votes:int,nominated:bool,hidden:bool,review:bool,latest:string}> $groups */
        $groups = [];
        foreach ($rows as $row) {
            $id = (int) $row['artist_id'];
            $created = (string) $row['created_at'];
            $hidden = (bool) $row['hidden'];
            $review = !$hidden && (bool) ($row['review'] ?? false);
            if (!isset($groups[$id])) {
                $groups[$id] = [
                    'artist_id' => $id,
                    'name' => $hidden ? '' : (string) $row['name'],
                    'votes' => 0,
                    'nominated' => false,
                    'hidden' => $hidden,
                    'review' => $review,
                    'latest' => $created,
                ];
            }
            $groups[$id]['votes']++;
            if ((bool) $row['is_nomination']) {
                $groups[$id]['nominated'] = true;
            }
            if ($created > $groups[$id]['latest']) {
                $groups[$id]['latest'] = $created;
            }
            if ($hidden) {
                $groups[$id]['hidden'] = true;
                $groups[$id]['review'] = false;
                $groups[$id]['name'] = '';
            } elseif ($review) {
                $groups[$id]['review'] = true;
            }
        }

        $list = array_values($groups);
        usort($list, static function (array $a, array $b): int {
            if ($a['votes'] !== $b['votes']) {
                return $b['votes'] <=> $a['votes'];
            }

            return strcmp($b['latest'], $a['latest']);
        });

        $public = [];
        foreach ($list as $item) {
            unset($item['latest']);
            $public[] = $item;
        }

        return $public;
    }
}
