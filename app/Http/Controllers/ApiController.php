<?php

namespace App\Http\Controllers;

use App\Enums\PhotoEnum;
use App\Models\AchievementOwnership;
use App\Models\ActivityParticipation;
use App\Models\EmailListSubscription;
use App\Models\Feedback;
use App\Models\FeedbackCategory;
use App\Models\FeedbackVote;
use App\Models\OrderLine;
use App\Models\Photo;
use App\Models\PhotoAlbum;
use App\Models\PhotoLikes;
use App\Models\PlayedVideo;
use App\Models\RfidCard;
use App\Models\User;
use Illuminate\Contracts\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Date;
use Random\RandomException;

class ApiController extends Controller
{
    /** @return JsonResponse */
    public function protubeUserDetails()
    {
        $user = Auth::user();

        if ($user) {
            return new JsonResponse([
                'authenticated' => true,
                'name' => $user->calling_name,
                'admin' => $user->hasPermissionTo('protube', 'web') || $user->isTempadmin() || $user->isTempadminLaterToday(),
                'id' => $user->id,
            ]);
        }

        return new JsonResponse(['authenticated' => false]);
    }

    public function protubePlayed(Request $request): void
    {
        abort_if($request->secret != Config::string('protube.protube_to_laravel_secret'), 403);

        $user = User::query()->findOrFail($request->user_id);
        $youtubeId = $request->video_id;
        $duration_played = $request->duration_played;
        $duration = $request->duration;
        $earlierSpotifyMatch = PlayedVideo::query()->where('video_id', $youtubeId)->whereNotNull('spotify_id')->orderBy('created_at', 'desc')->first();
        $title = urldecode($request->video_title);
        PlayedVideo::query()->create([
            'video_id' => $request->video_id,
            'video_title' => $title,
            'user_id' => $user->keep_protube_history ? $user->id : null,
            'spotify_id' => $earlierSpotifyMatch?->spotify_id,
            'spotify_name' => $earlierSpotifyMatch?->spotify_name,
            'duration_played' => $duration_played,
            'duration' => $duration,
        ]);
        PlayedVideo::query()->where('video_id', $youtubeId)->update(['video_title' => $title]);
    }

    /**
     * @throws RandomException
     */
    public function randomAlbum(): JsonResponse
    {
        // 30% chance the normal photo album is from the last year
        // 55-30 = 25% chance the album is from one year ago
        // 70-55 = 15% chance the album is from two years ago
        // 80-70 = 10% chance the album is from three years ago
        // 100-80 = 20% chance the album is older than 4 years
        $normal_distribution = [30, 55, 70, 80];

        // 10% chance the old photo is from the last year
        // 30-10 = 20% chance the album is from one year ago
        // 50-30 = 20% chance the album is from two years ago
        // 70-50 = 20% chance the album is from three years ago
        // 100-70 = 30% chance the album is older than 4 years
        $old_distribution = [10, 30, 50, 70];

        $photoAlbumId = $this->randomDistributedAlbum($normal_distribution);
        $oldAlbumId = $this->randomDistributedAlbum($old_distribution);
        if (! $photoAlbumId || ! $oldAlbumId) {
            return new JsonResponse(['error' => 'Failed to retrieve photos', 404]);
        }

        $photoAlbums = PhotoAlbum::query()
            ->withoutGlobalScopes()
            ->whereIn('id', [$photoAlbumId, $oldAlbumId])
            ->without('thumbPhoto')
            ->get(['id', 'name', 'date_taken']);

        $oldAlbum = $photoAlbums->where('id', $oldAlbumId)->first();
        $album = $photoAlbums->where('id', $photoAlbumId)->first();

        $photos = Photo::query()->whereIn('album_id', [$photoAlbumId, $oldAlbumId])->without('media')->reorder()->withoutGlobalScopes()->where('private', false)->get(['id', 'private', 'album_id']);
        $photos = $photos->where('album_id', $photoAlbumId)->random(6)->merge($photos->where('album_id', $oldAlbumId)->random(6));
        $photos->load('media');

        return new JsonResponse([
            'photos' => [
                'photos' => $photos->where('album_id', $photoAlbumId)->values()->map(fn (Photo $item): string => $item->getUrl(PhotoEnum::LARGE)),
                'album_name' => $album->name,
                'date_taken' => Date::createFromTimestamp($album->date_taken, date_default_timezone_get())->format('d-m-Y'),
            ],
            'old_photos' => [
                'photos' => $photos->where('album_id', $oldAlbumId)->values()->map(fn (Photo $item): string => $item->getUrl(PhotoEnum::LARGE)),
                'album_name' => $oldAlbum->name,
                'date_taken' => Date::createFromTimestamp($oldAlbum->date_taken, date_default_timezone_get())->format('d-m-Y'),
            ],
        ]);
    }

    /**
     * @param  array{0: int, 1: int, 2: int, 3: int}  $numbers
     *
     * @throws RandomException
     */
    private function randomDistributedAlbum(array $numbers): int
    {
        $privateQuery = PhotoAlbum::query()
            ->withoutGlobalScopes()
            ->where('private', false)
            ->where('published', true)
            ->withCount('items')
            ->having('items_count', '>=', 6)
            ->without('thumbPhoto');

        $random = random_int(1, 100);
        if ($random <= $numbers[0]) { // $numbers[0]% chance the album is from within the last year
            $candidates = Cache::remember('random_albums::last_year', Date::tomorrow(), fn () => (clone $privateQuery)->whereBetween('date_taken', [Date::now()->startOfDay()->subYears(1)->timestamp, Date::now()->endOfDay()->timestamp])->pluck('id'));
        } elseif ($random <= $numbers[1]) { // $numbers[1] - $numbers[0]% chance the album is from one year ago
            $candidates = Cache::remember('random_albums::one_year', Date::tomorrow(), fn () => (clone $privateQuery)->whereBetween('date_taken', [Date::now()->startOfDay()->subYears(2)->timestamp, Date::now()->endOfDay()->subYears(1)->timestamp])->pluck('id'));
        } elseif ($random <= $numbers[2]) {// $numbers[2] - $numbers[1]% chance the album is from two years ago
            $candidates = Cache::remember('random_albums::two_year', Date::tomorrow(), fn () => (clone $privateQuery)->whereBetween('date_taken', [Date::now()->startOfDay()->subYears(3)->timestamp, Date::now()->endOfDay()->subYears(2)->timestamp])->pluck('id'));
        } elseif ($random <= $numbers[3]) {// $numbers[3] - $numbers[2]% chance the album is from three years ago
            $candidates = Cache::remember('random_albums::three_year', Date::tomorrow(), fn () => (clone $privateQuery)->whereBetween('date_taken', [Date::now()->startOfDay()->subYears(4)->timestamp, Date::now()->endOfDay()->subYears(3)->timestamp])->pluck('id'));
        } else {// 100 - $numbers[3]% chance the album is older than 4 years
            $candidates = Cache::remember('random_albums::four_year', Date::tomorrow(), fn () => (clone $privateQuery)->where('date_taken', '<=', Date::now()->subYears(4)->timestamp)->pluck('id'));
        }

        return $candidates->random();
    }

    /** @return array<string, mixed> */
    public function gdprExport(): array
    {
        $user = Auth::user();
        $data = [];

        $data['user'] = $user->makeHidden(['id', 'member', 'photo', 'address', 'bank']);

        $data['member'] = $user->is_member ? $user->member->makeHidden(['id', 'user_id']) : null;

        $data['address'] = $user->address ? $user->address->makeHidden(['user_id']) : null;

        $data['bank_account'] = $user->bank ? $user->bank->makeHidden(['id', 'user_id']) : null;

        foreach (RfidCard::query()->where('user_id', $user->id)->get() as $rfid_card) {
            $data['rfid_cards'][] = [
                'card_id' => $rfid_card->card_id,
                'name' => $rfid_card->name,
                'added_at' => $rfid_card->created_at,
            ];
        }

        $activityParticipations = ActivityParticipation::query()
            ->with('activity.event')
            ->where('user_id', $user->id)
            ->get();
        foreach ($activityParticipations as $activity_participation) {
            $data['activities'][] = [
                'name' => $activity_participation->activity?->event?->title,
                'date' => $activity_participation->activity?->event ? Date::createFromTimestamp($activity_participation->activity->event->start, date_default_timezone_get())->format('Y-m-d') : null,
                'was_present' => $activity_participation->is_present,
                'backup' => $activity_participation->backup,
                'created_at' => $activity_participation->created_at,
                'updated_at' => $activity_participation->updated_at,
            ];
        }
        /** @var Collection<int, OrderLine>|null $orderlines */
        $orderlines = OrderLine::query()
            ->with('molliePayment')
            ->with('withdrawal')
            ->with('product')
            ->where('user_id', $user->id)
            ->get();

        foreach ($orderlines as $orderline) {
            $payment_method = null;
            if ($orderline->payed_with_cash) {
                $payment_method = 'cash_cashier';
            } elseif ($orderline->payed_with_bank_card) {
                $payment_method = 'bank_card_cashier';
            } elseif ($orderline->molliePayment) {
                $payment_method = sprintf('mollie_%s', $orderline->molliePayment->mollie_id);
            } elseif ($orderline->withdrawal) {
                $payment_method = sprintf('withdrawal_%s', $orderline->withdrawal->id);
            }

            $data['orders'][] = [
                'product' => $orderline->product->name,
                'units' => $orderline->units,
                'total_price' => $orderline->total_price,
                'payed_with' => $payment_method,
                'order_date' => $orderline->created_at,
            ];
        }

        foreach (PlayedVideo::query()->where('user_id', $user->id)->get() as $playedvideo) {
            $data['played_videos'][] = [
                'youtube_id' => $playedvideo->video_id,
                'youtube_name' => $playedvideo->video_title,
                'spotify_id' => $playedvideo->spotify_id != '' ? $playedvideo->spotify_id : null,
                'spotify_name' => $playedvideo->spotify_id != '' ? $playedvideo->spotify_name : null,
                'played_at' => $playedvideo->created_at,
            ];
        }

        foreach (EmailListSubscription::query()->with('emaillist')->where('user_id', $user->id)->get() as $list_subscription) {
            $data['list_subscription'][] = $list_subscription->emaillist ? $list_subscription->emaillist->name : null;
        }

        foreach (AchievementOwnership::query()->with('achievement')->where('user_id', $user->id)->get() as $achievement_granted) {
            $data['achievements'][] = [
                'name' => $achievement_granted->achievement->name,
                'description' => $achievement_granted->achievement->desc,
                'granted_on' => $achievement_granted->created_at,
            ];
        }

        foreach (PhotoLikes::query()->with('photo')->where('user_id', $user->id)->get() as $photo_like) {
            $data['liked_photos'][] = $photo_like->photo->getUrl();
        }

        foreach ($user->stickers()->get() as $sticker) {
            $data['stickers'][] = [
                'lat' => $sticker->lat,
                'lng' => $sticker->lng,
                'city' => $sticker->city,
                'country' => $sticker->country,
                'country_code' => $sticker->country_code,
            ];
        }

        foreach (FeedbackCategory::all() as $category) {
            foreach (Feedback::query()->where('user_id', $user->id)->where('feedback_category_id', $category->id)->get() as $feedback) {
                $data["placed_$category->url"][] = [
                    'feedback' => $feedback->feedback,
                    'created_at' => $feedback->created_at,
                    'accepted' => $feedback->accepted,
                    'reply' => $feedback->reply,
                ];
            }

            foreach (FeedbackVote::query()->with('feedback')->where('user_id', $user->id)->whereHas('feedback', static function (Builder $q) use ($category) {
                $q->where('feedback_category_id', $category->id);
            })->get() as $feedbackVote) {
                $data["liked_$category->url"][] = [
                    'feedback' => $feedbackVote->feedback->feedback,
                    'liked_at' => $feedbackVote->created_at,
                ];
            }
        }

        return $data;
    }

    public function discordVerifyMember(string $userId): JsonResponse
    {
        $user = User::query()->whereHas('discordAccount', function ($q) use ($userId) {
            $q->where('discord_id', $userId);
        })->first();

        if (! $user) {
            return new JsonResponse(['error' => 'No Proto user found with this Discord account linked.'], 404);
        }

        if (! $user->is_member) {
            return new JsonResponse(['error' => 'Failed to verify Proto membership. Please visit the Proto website to confirm your membership is approved.'], 403);
        }

        return new JsonResponse(['name' => $user->calling_name]);
    }
}
