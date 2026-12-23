<?php

use App\Http\Controllers\Api\AccountAccessController;
use App\Http\Controllers\Api\AccountDeletionController;
use App\Http\Controllers\Api\AccountExportController;
use App\Http\Controllers\Api\AccountSecurityController;
use App\Http\Controllers\Api\AccountSuspensionController;
use App\Http\Controllers\Api\AchievementController;
use App\Http\Controllers\Api\AnimeController;
use App\Http\Controllers\Api\AnimeVideoController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\AvatarController;
use App\Http\Controllers\Api\CatalogFilterController;
use App\Http\Controllers\Api\CatalogSourceController;
use App\Http\Controllers\Api\ChallengeController;
use App\Http\Controllers\Api\ChallengeModerationController;
use App\Http\Controllers\Api\CharacterController;
use App\Http\Controllers\Api\CharacterListController;
use App\Http\Controllers\Api\CharacterNicknameController;
use App\Http\Controllers\Api\CharacterQuoteController;
use App\Http\Controllers\Api\CloseFriendController;
use App\Http\Controllers\Api\CollectionController;
use App\Http\Controllers\Api\CompatibilityController;
use App\Http\Controllers\Api\ConversationController;
use App\Http\Controllers\Api\DescriptionImportController;
use App\Http\Controllers\Api\DiscoverController;
use App\Http\Controllers\Api\EmailChangeController;
use App\Http\Controllers\Api\FavoriteController;
use App\Http\Controllers\Api\FavoriteFolderController;
use App\Http\Controllers\Api\FeedController;
use App\Http\Controllers\Api\FollowController;
use App\Http\Controllers\Api\FollowRequestController;
use App\Http\Controllers\Api\FollowSuggestionController;
use App\Http\Controllers\Api\FranchiseController;
use App\Http\Controllers\Api\FranchiseListController;
use App\Http\Controllers\Api\HiddenReviewController;
use App\Http\Controllers\Api\ImageProxyController;
use App\Http\Controllers\Api\ImportRunController;
use App\Http\Controllers\Api\LegalController;
use App\Http\Controllers\Api\LibraryStatsController;
use App\Http\Controllers\Api\MessageController;
use App\Http\Controllers\Api\MessageReportController;
use App\Http\Controllers\Api\ModerationController;
use App\Http\Controllers\Api\NotificationController;
use App\Http\Controllers\Api\OnboardingController;
use App\Http\Controllers\Api\PremiereController;
use App\Http\Controllers\Api\PrivacyController;
use App\Http\Controllers\Api\ProfileController;
use App\Http\Controllers\Api\PushController;
use App\Http\Controllers\Api\RealtimeController;
use App\Http\Controllers\Api\RecapController;
use App\Http\Controllers\Api\ReviewInteractionController;
use App\Http\Controllers\Api\SeasonFriendsController;
use App\Http\Controllers\Api\TeamController;
use App\Http\Controllers\Api\TierController;
use App\Http\Controllers\Api\TierShareController;
use App\Http\Controllers\Api\UserBlockController;
use App\Http\Controllers\Api\UsernameController;
use App\Http\Controllers\Api\UserReportController;
use App\Http\Controllers\GoogleAuthController;
use App\Http\Middleware\EnforceApiLimits;
use App\Http\Middleware\EnsureAccountActive;
use App\Http\Middleware\EnsureEmailVerified;
use App\Http\Middleware\TouchLastSeen;
use App\Services\Avatars;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::group(['prefix' => 'v1'], function () {
    Route::post('/password/forgot', [AccountSecurityController::class, 'forgotPassword'])->middleware('throttle:account');
    Route::post('/password/reset', [AccountSecurityController::class, 'resetPassword'])->middleware('throttle:account');
    Route::get('/email/verify/{id}/{hash}', [AccountSecurityController::class, 'verifyEmail'])
        ->middleware('throttle:account')->name('verification.verify');
    Route::get('/email/change/{id}/{hash}', [EmailChangeController::class, 'confirm'])
        ->middleware('throttle:account')->whereNumber('id')->name('email.change.confirm');
    Route::post('/register', [AuthController::class, 'register'])
        ->middleware('throttle:auth');
    Route::post('/login', [AuthController::class, 'login'])
        ->middleware('throttle:auth');
    // Formas de entrar ligadas neste servidor (hoje, só o Google).
    Route::get('/auth/providers', [GoogleAuthController::class, 'providers'])->middleware('throttle:read');
    Route::get('/usernames/availability', [UsernameController::class, 'availability'])->middleware('throttle:search');
    Route::middleware('throttle:read')->group(function () {
        Route::get('/public/tier-shares/{token}', [TierShareController::class, 'show'])->where('token', '[A-Za-z0-9]{20}');
        Route::get('/public/tier-shares/{token}/image', [TierShareController::class, 'image'])->where('token', '[A-Za-z0-9]{20}');
        Route::get('/public/catalog-source', CatalogSourceController::class);
        Route::get('/public/legal', [LegalController::class, 'show']);
    });
    // Fora do limite de leitura: uma tela mostra muitos avatares, e o token muda a cada troca.
    Route::get('/public/avatars/{file}', [AvatarController::class, 'show'])->where('file', Avatars::FILE_PATTERN)->name('avatars.show');

    Route::middleware(['auth:sanctum', EnsureAccountActive::class, TouchLastSeen::class, EnsureEmailVerified::class, EnforceApiLimits::class])->group(function () {
        Route::post('/logout', [AuthController::class, 'logout']);
        Route::put('/me/email', [EmailChangeController::class, 'update'])->middleware('throttle:account');
        Route::delete('/me/email', [EmailChangeController::class, 'destroy']);
        Route::post('/logout-all', [AuthController::class, 'logoutAll']);
        Route::put('/password', [AccountSecurityController::class, 'changePassword'])->middleware('throttle:account');
        Route::post('/me/password', [AccountSecurityController::class, 'createPassword'])->middleware('throttle:account');
        Route::delete('/me/google', [AccountSecurityController::class, 'unlinkGoogle'])->middleware('throttle:account');
        Route::post('/email/verification-notification', [AccountSecurityController::class, 'resendVerification'])->middleware('throttle:account');
        Route::get('/imports/{importRun}', [ImportRunController::class, 'show']);
        Route::delete('/imports/{importRun}', [ImportRunController::class, 'destroy']);
        Route::get('/user', function (Request $request) {
            return $request->user()->sessionData();
        });

        // Entrada no canal de tempo real; muitas reconexões usam só a consulta periódica.
        Route::post('/broadcasting/auth', [RealtimeController::class, 'authorizeChannel'])->middleware('throttle:read');

        Route::get('/profile/me', [ProfileController::class, 'me']);
        Route::put('/profile/me', [ProfileController::class, 'update']);
        Route::post('/me/avatar', [AvatarController::class, 'store'])->middleware('throttle:avatar');
        Route::get('/me/export', [AccountExportController::class, 'show']);
        Route::post('/me/export', [AccountExportController::class, 'store'])->middleware('throttle:account');
        Route::get('/me/export/download', [AccountExportController::class, 'download']);
        Route::post('/me/deletion', [AccountDeletionController::class, 'store'])->middleware('throttle:account');
        Route::post('/me/terms', [LegalController::class, 'accept']);
        Route::delete('/me/avatar', [AvatarController::class, 'destroy']);
        Route::get('/me/username', [UsernameController::class, 'show']);
        Route::put('/me/username', [UsernameController::class, 'update']);
        Route::get('/me/privacy', [PrivacyController::class, 'show']);
        Route::patch('/me/privacy', [PrivacyController::class, 'update']);
        Route::get('/me/hidden-reviews', [HiddenReviewController::class, 'index']);
        Route::put('/me/hidden-reviews/{franchise}', [HiddenReviewController::class, 'store'])->whereNumber('franchise');
        Route::delete('/me/hidden-reviews/{franchise}', [HiddenReviewController::class, 'destroy'])->whereNumber('franchise');
        Route::get('/me/push', [PushController::class, 'show']);
        Route::patch('/me/push/preferences', [PushController::class, 'update']);
        Route::post('/me/push/devices', [PushController::class, 'store']);
        Route::delete('/me/push/devices/{device}', [PushController::class, 'destroy'])->whereNumber('device');
        Route::post('/me/push/devices/{device}/test', [PushController::class, 'test'])->whereNumber('device')->middleware('throttle:account');
        Route::get('/profile/{user}', [ProfileController::class, 'show'])->name('profile.show');

        Route::get('/users/search', [ProfileController::class, 'search']);
        Route::post('/users/{user}/follow', [FollowController::class, 'follow']);
        Route::patch('/users/{user}/follow', [FollowController::class, 'update']);
        Route::delete('/users/{user}/follow', [FollowController::class, 'unfollow']);
        Route::get('/users/{user}/compatibility', [CompatibilityController::class, 'show'])->whereNumber('user');
        Route::get('/users/{user}/followers', [FollowController::class, 'followers']);
        Route::get('/users/{user}/following', [FollowController::class, 'following']);

        Route::get('/me/suggestions', [FollowSuggestionController::class, 'index']);
        Route::get('/me/discover', [DiscoverController::class, 'index']);
        Route::put('/me/discover/dismissals/{franchise}', [DiscoverController::class, 'dismiss'])->whereNumber('franchise');
        Route::delete('/me/discover/dismissals/{franchise}', [DiscoverController::class, 'restore'])->whereNumber('franchise');
        Route::get('/me/onboarding/picks', [OnboardingController::class, 'picks']);
        Route::post('/me/onboarding', [OnboardingController::class, 'store'])->middleware('throttle:social');
        Route::get('/me/follow-requests', [FollowRequestController::class, 'index']);
        Route::middleware(['verified', 'throttle:social'])->group(function (): void {
            Route::patch('/follow-requests/{followRequest}', [FollowRequestController::class, 'update'])->whereNumber('followRequest');
            Route::delete('/me/followers/{user}', [FollowController::class, 'removeFollower'])->whereNumber('user');
        });
        Route::get('/me/close-friends', [CloseFriendController::class, 'index']);
        Route::get('/me/close-friend-invitations', [CloseFriendController::class, 'invitations']);
        Route::middleware(['verified', 'throttle:social'])->group(function (): void {
            Route::post('/users/{user}/close-friends', [CloseFriendController::class, 'store']);
            Route::patch('/close-friend-invitations/{membership}', [CloseFriendController::class, 'update'])->whereNumber('membership');
            Route::delete('/close-friends/{membership}', [CloseFriendController::class, 'destroy'])->whereNumber('membership');
        });

        Route::get('/me/tier-shares', [TierShareController::class, 'index']);
        Route::get('/me/quote-suggestions', [CharacterQuoteController::class, 'mine']);
        Route::post('/me/achievements/check', [AchievementController::class, 'unseen']);
        Route::get('/me/recap/years', [RecapController::class, 'years']);
        Route::get('/me/recap/{year}', [RecapController::class, 'show'])->whereNumber('year');
        Route::get('/me/recap/week/{date}', [RecapController::class, 'week'])->where('date', '\d{4}-\d{2}-\d{2}');
        Route::get('/users/{user}/achievements', [AchievementController::class, 'show'])->whereNumber('user');
        Route::post('/me/tier-shares/{category}', [TierShareController::class, 'store'])->where('category', 'franchise|character')->middleware('throttle:social');
        Route::delete('/me/tier-shares/{category}', [TierShareController::class, 'destroy'])->where('category', 'franchise|character');
        Route::get('/users/{user}/tier-settings/{category}', [TierController::class, 'userTiers'])->whereNumber('user')->where('category', 'franchise|anime|character');
        Route::get('/me/tier-templates', [TierController::class, 'templates']);
        Route::post('/me/tier-templates', [TierController::class, 'storeTemplate']);
        Route::delete('/me/tier-templates/{template}', [TierController::class, 'destroyTemplate'])->whereNumber('template');
        Route::get('/me/tier-settings/{category}', [TierController::class, 'show'])->where('category', 'franchise|anime|character');
        Route::put('/me/tier-settings/{category}', [TierController::class, 'update'])->where('category', 'franchise|anime|character');
        Route::patch('/me/tier-settings/{category}/items/{entry}/position', [TierController::class, 'position'])->where('category', 'franchise|anime|character')->whereNumber('entry');
        Route::delete('/me/tier-settings/{category}/tiers/{tier}/custom-order', [TierController::class, 'resetOrder'])->where('category', 'franchise|anime|character')->whereNumber('tier');
        Route::get('/media/image', [ImageProxyController::class, 'show']);
        Route::get('/seasons/current/friends', [SeasonFriendsController::class, 'index']);
        Route::get('/collections', [CollectionController::class, 'index']);
        Route::get('/collections/{collection}', [CollectionController::class, 'show'])->whereNumber('collection');
        Route::get('/collections/{collection}/comments', [CollectionController::class, 'comments'])->whereNumber('collection');
        Route::get('/users/{user}/collections', [CollectionController::class, 'userIndex'])->whereNumber('user');
        Route::middleware(['verified', 'throttle:social'])->group(function () {
            Route::post('/collections', [CollectionController::class, 'store']);
            Route::patch('/collections/{collection}', [CollectionController::class, 'update'])->whereNumber('collection');
            Route::delete('/collections/{collection}', [CollectionController::class, 'destroy'])->whereNumber('collection');
            Route::post('/collections/{collection}/items', [CollectionController::class, 'addItem'])->whereNumber('collection');
            Route::put('/collections/{collection}/items/order', [CollectionController::class, 'reorder'])->whereNumber('collection');
            Route::patch('/collections/{collection}/items/{item}', [CollectionController::class, 'updateItem'])->whereNumber('collection')->whereNumber('item');
            Route::delete('/collections/{collection}/items/{item}', [CollectionController::class, 'removeItem'])->whereNumber('collection')->whereNumber('item');
            Route::post('/collections/{collection}/follow', [CollectionController::class, 'follow'])->whereNumber('collection');
            Route::delete('/collections/{collection}/follow', [CollectionController::class, 'unfollow'])->whereNumber('collection');
            Route::post('/collections/{collection}/comments', [CollectionController::class, 'comment'])->whereNumber('collection');
            Route::delete('/collection-comments/{comment}', [CollectionController::class, 'deleteComment'])->whereNumber('comment');
        });
        Route::get('/challenges', [ChallengeController::class, 'index']);
        Route::get('/challenges/{challenge}', [ChallengeController::class, 'show']);
        Route::get('/challenges/{challenge}/ranking', [ChallengeController::class, 'ranking']);
        Route::get('/users/{user}/challenge-entries', [ChallengeController::class, 'userEntries'])->whereNumber('user');
        Route::middleware(['verified', 'throttle:social'])->group(function () {
            Route::put('/challenges/{challenge}/entry', [ChallengeController::class, 'saveEntry']);
            Route::delete('/challenges/{challenge}/entry', [ChallengeController::class, 'destroyEntry']);
            Route::post('/challenge-suggestions', [ChallengeController::class, 'suggest']);
        });
        Route::get('/moderation/challenges', [ChallengeModerationController::class, 'index']);
        Route::post('/moderation/challenges', [ChallengeModerationController::class, 'store']);
        Route::patch('/moderation/challenges/{challenge}', [ChallengeModerationController::class, 'update'])->whereNumber('challenge');
        Route::delete('/moderation/challenges/{challenge}', [ChallengeModerationController::class, 'destroy'])->whereNumber('challenge');
        Route::get('/moderation/character-quotes', [CharacterQuoteController::class, 'adminIndex']);
        Route::post('/moderation/character-quotes', [CharacterQuoteController::class, 'store']);
        Route::post('/moderation/character-quotes/import', [CharacterQuoteController::class, 'import']);
        Route::patch('/moderation/character-quotes/{quote}', [CharacterQuoteController::class, 'update'])->whereNumber('quote');
        Route::delete('/moderation/character-quotes/{quote}', [CharacterQuoteController::class, 'destroy'])->whereNumber('quote');
        Route::post('/moderation/descriptions/import', [DescriptionImportController::class, 'store']);
        Route::get('/moderation/characters/{character}/nicknames', [CharacterNicknameController::class, 'index'])->whereNumber('character');
        Route::post('/moderation/characters/{character}/nicknames', [CharacterNicknameController::class, 'store'])->whereNumber('character');
        Route::delete('/moderation/character-nicknames/{nickname}', [CharacterNicknameController::class, 'destroy'])->whereNumber('nickname');
        Route::post('/moderation/character-nicknames/{nickname}/restore', [CharacterNicknameController::class, 'restore'])->whereNumber('nickname');
        Route::get('/feed', [FeedController::class, 'index']);
        Route::get('/users/{user}/favorites', [FavoriteController::class, 'userSummary'])->whereNumber('user');
        Route::get('/users/{user}/favorites/catalog', [FavoriteController::class, 'userCatalog'])->whereNumber('user');
        Route::get('/me/favorites', [FavoriteController::class, 'summary']);
        Route::get('/me/favorites/texts', [FavoriteController::class, 'texts']);
        Route::get('/me/favorites/catalog', [FavoriteController::class, 'catalog']);
        Route::get('/favorite-folders', [FavoriteFolderController::class, 'index']);
        Route::get('/favorite-folders/{favoriteFolder}', [FavoriteFolderController::class, 'show'])->whereNumber('favoriteFolder');
        Route::middleware(['verified', 'throttle:social'])->group(function () {
            Route::post('/favorite-folders', [FavoriteFolderController::class, 'store']);
            Route::patch('/favorite-folders/{favoriteFolder}', [FavoriteFolderController::class, 'update'])->whereNumber('favoriteFolder');
            Route::delete('/favorite-folders/{favoriteFolder}', [FavoriteFolderController::class, 'destroy'])->whereNumber('favoriteFolder');
            Route::patch('/me/favorites/catalog/{catalogFavorite}', [FavoriteController::class, 'updateCatalog'])->whereNumber('catalogFavorite');
            Route::delete('/me/favorites/catalog/{catalogFavorite}', [FavoriteController::class, 'destroyCatalog'])->whereNumber('catalogFavorite');
            Route::delete('/me/favorites/texts/{interaction}', [FavoriteController::class, 'destroyText'])->whereNumber('interaction');
            Route::match(['POST', 'DELETE'], '/comments/{comment}/favorite', [FavoriteController::class, 'comment'])->whereNumber('comment');
            Route::match(['POST', 'DELETE'], '/anime/{anime}/favorite', [FavoriteController::class, 'anime'])->whereNumber('anime');
            Route::match(['POST', 'DELETE'], '/anime/franchises/{franchise}/favorite', [FavoriteController::class, 'franchise'])->whereNumber('franchise');
            Route::match(['POST', 'DELETE'], '/character/{character}/favorite', [FavoriteController::class, 'character'])->whereNumber('character');
            Route::match(['POST', 'DELETE'], '/anime/lists/{franchiseList}/favorite', [FavoriteController::class, 'franchiseList'])->whereNumber('franchiseList');
        });
        Route::get('/blocks', [UserBlockController::class, 'index']);
        Route::post('/users/{user}/block', [UserBlockController::class, 'store'])->middleware('throttle:social');
        Route::delete('/users/{user}/block', [UserBlockController::class, 'destroy']);
        Route::get('/notifications', [NotificationController::class, 'index']);
        Route::get('/notifications/unread-count', [NotificationController::class, 'unreadCount']);
        Route::post('/notifications/read-all', [NotificationController::class, 'readAll']);
        Route::patch('/notifications/{notification}', [NotificationController::class, 'update'])->whereUuid('notification');
        // Mensagens privadas: ler exige só a sessão; escrever, e-mail verificado e limite por minuto.
        Route::get('/conversations', [ConversationController::class, 'index']);
        Route::get('/conversations/unread-count', [ConversationController::class, 'unread']);
        Route::get('/conversations/{conversation}', [ConversationController::class, 'show'])->whereNumber('conversation');
        Route::get('/conversations/{conversation}/messages', [MessageController::class, 'index'])->whereNumber('conversation');
        Route::patch('/conversations/{conversation}/read', [ConversationController::class, 'read'])->whereNumber('conversation');
        Route::middleware(['verified', 'throttle:social'])->group(function (): void {
            Route::post('/conversations', [ConversationController::class, 'store']);
            Route::post('/conversations/{conversation}/accept', [ConversationController::class, 'accept'])->whereNumber('conversation');
            Route::post('/conversations/{conversation}/decline', [ConversationController::class, 'decline'])->whereNumber('conversation');
            Route::post('/conversations/{conversation}/messages', [MessageController::class, 'store'])->whereNumber('conversation');
            Route::delete('/messages/{message}', [MessageController::class, 'destroy'])->whereNumber('message');
            Route::post('/messages/{message}/reports', [MessageController::class, 'report'])->whereNumber('message');
        });
        Route::get('/moderation/message-reports', [MessageReportController::class, 'index'])->middleware('verified');
        Route::patch('/moderation/message-reports/{report}', [MessageReportController::class, 'update'])->whereNumber('report');
        Route::get('/moderation/reports', [ModerationController::class, 'index'])->middleware('verified');
        Route::get('/moderation/reports/open', [UserReportController::class, 'open'])->middleware('verified');
        Route::get('/moderation/user-reports', [UserReportController::class, 'index'])->middleware('verified');
        Route::patch('/moderation/user-reports/{report}', [UserReportController::class, 'update'])->whereNumber('report');
        Route::get('/moderation/events', [ModerationController::class, 'events'])->middleware('verified');
        Route::patch('/moderation/users/{user}/suspension', [AccountSuspensionController::class, 'update'])->whereNumber('user');
        Route::patch('/moderation/reports/{report}', [ModerationController::class, 'update']);
        Route::get('/moderation/team', [TeamController::class, 'index'])->middleware('verified');
        Route::post('/moderation/team', [TeamController::class, 'store']);
        Route::delete('/moderation/team/{user}', [TeamController::class, 'destroy'])->whereNumber('user');
        Route::get('/moderation/accounts', [AccountAccessController::class, 'index']);
        Route::get('/moderation/accounts/online', [AccountAccessController::class, 'online']);
        Route::get('/moderation/accounts/{user}', [AccountAccessController::class, 'show'])->whereNumber('user');
        Route::get('/moderation/accounts/{user}/access-logs', [AccountAccessController::class, 'logs'])->whereNumber('user');
        Route::post('/moderation/accounts/{user}/revoke-sessions', [AccountAccessController::class, 'revoke'])->whereNumber('user');
        Route::group(['prefix' => 'reviews/{kind}/{reviewId}', 'where' => ['kind' => 'franchise|anime|character', 'reviewId' => '[0-9]+']], function () {
            Route::get('/', [ReviewInteractionController::class, 'show']);
            Route::get('/comments', [ReviewInteractionController::class, 'index']);
            Route::get('/mentions', [ReviewInteractionController::class, 'mentionable']);
            Route::middleware(['verified', 'throttle:social'])->group(function () {
                Route::post('/comments', [ReviewInteractionController::class, 'store']);
                Route::post('/reports', [ReviewInteractionController::class, 'report']);
                Route::post('/{interaction}', [ReviewInteractionController::class, 'interact'])->where('interaction', 'like|share|favorite');
                Route::delete('/{interaction}', [ReviewInteractionController::class, 'uninteract'])->where('interaction', 'like|share|favorite');
            });
        });
        Route::middleware(['verified', 'throttle:social'])->group(function () {
            Route::patch('/comments/{comment}', [ReviewInteractionController::class, 'update']);
            Route::delete('/comments/{comment}', [ReviewInteractionController::class, 'destroy']);
            Route::post('/comments/{comment}/reports', [ReviewInteractionController::class, 'reportComment']);
            Route::post('/users/{user}/reports', [UserReportController::class, 'store'])->whereNumber('user');
        });

        Route::group(['prefix' => 'anime'], function () {
            Route::group(['prefix' => 'lists'], function () {
                Route::get('/filters', [CatalogFilterController::class, 'lists']);
                Route::get('/seasons', [FranchiseListController::class, 'seasons']);
                Route::get('/statuses', [FranchiseListController::class, 'statuses']);
                Route::get('/', [FranchiseListController::class, 'index']);
                Route::post('/', [FranchiseListController::class, 'store']);
                Route::get('/{franchiseList}', [FranchiseListController::class, 'show']);
                Route::get('/{franchiseList}/history/{history}', [FranchiseListController::class, 'history'])->where('history', 'reviews|scores');
                Route::get('/{franchiseList}/seasons/{animeList}/history/{history}', [FranchiseListController::class, 'seasonHistory'])->where('history', 'reviews|scores');
                Route::put('/{franchiseList}', [FranchiseListController::class, 'update']);
                Route::patch('/{franchiseList}', [FranchiseListController::class, 'update']);
                Route::delete('/{franchiseList}', [FranchiseListController::class, 'destroy']);
                Route::patch('/{franchiseList}/seasons/{animeList}', [FranchiseListController::class, 'updateSeason']);
                Route::patch('/{franchiseList}/reviews/{review}', [FranchiseListController::class, 'updateReviewVisibility']);
                Route::delete('/{franchiseList}/reviews/{review}', [FranchiseListController::class, 'destroyReview']);
                Route::patch('/{franchiseList}/seasons/{animeList}/reviews/{review}', [FranchiseListController::class, 'updateSeasonReviewVisibility']);
                Route::delete('/{franchiseList}/seasons/{animeList}/reviews/{review}', [FranchiseListController::class, 'destroySeasonReview']);
            });

            Route::get('/users/{user}/lists/seasons', [FranchiseListController::class, 'publicSeasons']);
            Route::get('/filters', [CatalogFilterController::class, 'anime']);
            Route::get('/genres', [CatalogFilterController::class, 'related'])->defaults('kind', 'genres');
            Route::get('/tags', [CatalogFilterController::class, 'related'])->defaults('kind', 'tags');
            Route::get('/studios', [CatalogFilterController::class, 'related'])->defaults('kind', 'studios');
            Route::get('/users/{user}/lists', [FranchiseListController::class, 'publicIndex']);
            Route::get('/users/{user}/stats', [LibraryStatsController::class, 'show'])->whereNumber('user');

            Route::get('/', [AnimeController::class, 'index']);
            Route::get('/search', [AnimeController::class, 'search']);
            Route::get('/random', [AnimeController::class, 'random']);
            Route::get('/premieres', PremiereController::class);
            Route::get('/all', [AnimeController::class, 'all']);
            Route::post('/import', [ImportRunController::class, 'anime'])
                ->middleware(['permission:anime.import', 'throttle:import']);

            Route::group(['prefix' => 'videos'], function () {
                Route::get('/types', [AnimeVideoController::class, 'types']);
                Route::get('/sources', [AnimeVideoController::class, 'sources']);
                Route::get('/me', [AnimeVideoController::class, 'me']);
                Route::get('/', [AnimeVideoController::class, 'index']);
                Route::post('/', [AnimeVideoController::class, 'store']);
                Route::get('/{animeVideo}', [AnimeVideoController::class, 'show']);
                Route::put('/{animeVideo}', [AnimeVideoController::class, 'update']);
                Route::patch('/{animeVideo}', [AnimeVideoController::class, 'update']);
                Route::delete('/{animeVideo}', [AnimeVideoController::class, 'destroy']);
            });

            Route::group(['prefix' => 'franchises'], function () {
                Route::get('/filters', [CatalogFilterController::class, 'franchises']);
                Route::get('/search', [FranchiseController::class, 'search']);
                Route::get('/', [FranchiseController::class, 'index']);
                Route::get('/{franchise}/videos', [AnimeVideoController::class, 'byFranchise']);
                Route::get('/{franchise}', [FranchiseController::class, 'show']);
            });

            Route::get('/{anime}', [AnimeController::class, 'show']);
        })->middleware('permission:anime.view|anime.import');

        Route::group(['prefix' => 'character'], function () {
            Route::get('/lists', [CharacterListController::class, 'index']);
            Route::post('/lists', [CharacterListController::class, 'store']);
            Route::get('/users/{user}/lists', [CharacterListController::class, 'publicIndex']);
            Route::patch('/lists/{characterList}', [CharacterListController::class, 'update'])->whereNumber('characterList');
            Route::delete('/lists/{characterList}', [CharacterListController::class, 'destroy'])->whereNumber('characterList');
            Route::get('/lists/{characterList}/history/reviews', [CharacterListController::class, 'history'])->whereNumber('characterList');
            Route::patch('/lists/{characterList}/reviews/{review}', [CharacterListController::class, 'visibility'])->whereNumber('characterList')->whereNumber('review');
            Route::delete('/lists/{characterList}/reviews/{review}', [CharacterListController::class, 'deleteReview'])->whereNumber('characterList')->whereNumber('review');
            Route::get('/quotes', [CharacterQuoteController::class, 'catalog']);
            Route::get('/quotes/random', [CharacterQuoteController::class, 'random']);
            Route::get('/quotes/ranking', [CharacterQuoteController::class, 'ranking']);
            Route::middleware(['verified', 'throttle:social'])->group(function () {
                Route::post('/quotes', [CharacterQuoteController::class, 'suggest']);
                Route::post('/quotes/{quote}/like', [CharacterQuoteController::class, 'like'])->whereNumber('quote');
                Route::delete('/quotes/{quote}/like', [CharacterQuoteController::class, 'unlike'])->whereNumber('quote');
            });
            Route::get('/{character}/quotes', [CharacterQuoteController::class, 'index'])->whereNumber('character');
            Route::get('/filters', [CatalogFilterController::class, 'characters']);
            Route::get('/', [CharacterController::class, 'index']);
            Route::get('/search', [CharacterController::class, 'search']);
            Route::get('/{character}', [CharacterController::class, 'show']);
            Route::post('/import', [ImportRunController::class, 'character'])
                ->middleware(['permission:character.import', 'throttle:import']);
        })->middleware('permission:character.view|character.import');
    });
});
