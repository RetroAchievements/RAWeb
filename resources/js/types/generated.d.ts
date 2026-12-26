declare namespace App.Api.V2.PlayerAchievementSets {
export type PlayerAchievementSetAwardKind = 'completed' | 'mastered';
}
declare namespace App.Api.V2.PlayerGames {
export type PlayerGameAwardKind = 'beaten-casual' | 'beaten-hardcore';
}
declare namespace App.Api.V2.UserAwards {
export type UserAwardKind = 'achievement-points-yield' | 'achievement-unlocks-yield' | 'beaten-casual' | 'beaten-hardcore' | 'certified-legend' | 'completed' | 'event' | 'mastered' | 'media-contribution' | 'patreon-supporter' | 'playtest';
}
declare namespace App.Community.Data {
export type AchievementChecklistGroup = {
header: string;
achievements: Array<App.Platform.Data.Achievement>;
};
export type AchievementChecklistPageProps = {
player: App.Data.User;
groups: Array<App.Community.Data.AchievementChecklistGroup>;
};
export type ActivePlayer = {
user: App.Data.User;
game: App.Platform.Data.Game;
};
export type Comment = {
id: number;
commentableId: number;
commentableType: App.Community.Enums.CommentableType;
payload: string;
createdAt: string;
updatedAt: string | null;
user: App.Data.User;
canDelete: boolean;
canReport: boolean;
isAutomated: boolean;
url: string | null;
};
export type CommentPageProps<TItems = App.Community.Data.Comment> = {
achievement: App.Platform.Data.Achievement | undefined;
game: App.Platform.Data.Game | undefined;
leaderboard: App.Platform.Data.Leaderboard | undefined;
targetUser: App.Data.User | undefined;
can: App.Data.UserPermissions;
canComment: boolean;
isSubscribed: boolean;
paginatedComments: App.Data.PaginatedData<TItems>;
};
export type DeveloperFeedPageProps<TItems = App.Community.Data.ActivePlayer> = {
developer: App.Data.User;
unlocksContributed: number;
pointsContributed: number;
awardsContributed: number;
leaderboardEntriesContributed: number;
activePlayers: App.Data.PaginatedData<TItems>;
recentUnlocks: Array<App.Community.Data.FeedRecentUnlock>;
recentPlayerBadges: Array<App.Community.Data.RecentPlayerBadge>;
recentLeaderboardEntries: Array<App.Community.Data.RecentLeaderboardEntry>;
};
export type FeedRecentUnlock = {
achievement: App.Platform.Data.Achievement;
game: App.Platform.Data.Game;
user: App.Data.User;
unlockedAt: string;
isHardcore: boolean;
};
export type GameActivitySnapshot = {
game: App.Platform.Data.Game;
playerCount: number;
trendingReason: App.Community.Enums.TrendingReason | null;
event: App.Platform.Data.Event | null;
};
export type GameChecklistPageProps = {
player: App.Data.User;
groups: Array<App.Community.Data.GameGroup>;
};
export type GameGroup = {
header: string;
masteredCount: number;
completedCount: number;
beatenCount: number;
beatenCasualCount: number;
games: Array<App.Platform.Data.GameListEntry>;
};
export type GameSetRequestsPageProps = {
game: App.Platform.Data.Game;
initialRequestors: Array<App.Data.User>;
deferredRequestors: any | any;
totalCount: number;
};
export type Message = {
id: number;
body: string;
createdAt: string;
author?: App.Data.User;
sentBy?: App.Data.User | null;
};
export type MessageThreadCreatePageProps = {
toUser: App.Data.User | null;
message: string | null;
subject: string | null;
templateKind: App.Community.Enums.MessageThreadTemplateKind | null;
senderUserAvatarUrl: string | null;
senderUserDisplayName: string;
reportableType: App.Community.Enums.ModerationReportableType | null;
reportableId: number | null;
};
export type MessageThread = {
id: number;
title: string;
numMessages: number;
lastMessage?: App.Community.Data.Message;
isUnread: boolean;
messages?: Array<App.Community.Data.Message>;
participants?: Array<App.Data.User>;
};
export type MessageThreadIndexPageProps<TItems = App.Community.Data.MessageThread> = {
can: App.Data.UserPermissions;
paginatedMessageThreads: App.Data.PaginatedData<TItems>;
unreadMessageCount: number;
senderUserDisplayName: string;
selectableInboxDisplayNames: Array<string>;
};
export type MessageThreadShowPageProps<TItems = App.Community.Data.Message> = {
messageThread: App.Community.Data.MessageThread;
paginatedMessages: App.Data.PaginatedData<TItems>;
dynamicEntities: App.Community.Data.ShortcodeDynamicEntities;
can: App.Data.UserPermissions;
canReply: boolean;
senderUserAvatarUrl: string | null;
senderUserDisplayName: string;
};
export type PatreonSupportersPageProps = {
recentSupporters: Array<App.Data.User>;
initialTier2Supporters: Array<App.Data.User>;
deferredTier2Supporters: any | any;
tier2Count: number;
initialTier1Supporters: Array<App.Data.User>;
deferredTier1Supporters: any | any;
tier1Count: number;
};
export type RecentLeaderboardEntry = {
leaderboard: App.Platform.Data.Leaderboard;
leaderboardEntry: App.Platform.Data.LeaderboardEntry;
game: App.Platform.Data.Game;
user: App.Data.User;
submittedAt: string;
};
export type RecentPlayerBadge = {
game: App.Platform.Data.Game;
awardType: string;
user: App.Data.User;
earnedAt: string;
};
export type RecentPostsPageProps<TItems = App.Data.ForumTopic> = {
paginatedTopics: App.Data.PaginatedData<TItems>;
};
export type RedirectPagePropsData = {
url: string;
};
export type ShortcodeDynamicEntities = {
users: Array<App.Data.User>;
tickets: Array<App.Platform.Data.Ticket>;
achievements: Array<App.Platform.Data.Achievement>;
games: Array<App.Platform.Data.Game>;
hubs: Array<App.Platform.Data.GameSet>;
events: Array<App.Platform.Data.Event>;
convertedBody: string;
};
export type Subscription = {
id: number;
subjectType: App.Community.Enums.SubscriptionSubjectType;
subjectId: number;
state: boolean;
user?: App.Data.User;
};
export type UnsubscribeShowPageProps = {
success: boolean;
error: string | null;
descriptionKey: string | null;
descriptionParams: Record<string, string> | null;
undoToken: string | null;
};
export type UserGameListPageProps<TItems = App.Platform.Data.GameListEntry> = {
paginatedGameListEntries: App.Data.PaginatedData<TItems>;
filterableSystemOptions: Array<App.Platform.Data.System>;
can: App.Data.UserPermissions;
persistenceCookieName: string;
persistedViewPreferences: Record<string, any> | null;
defaultDesktopPageSize: number;
};
export type UserRecentPostsPageProps<TItems = App.Data.ForumTopic> = {
targetUser: App.Data.User;
paginatedTopics: App.Data.PaginatedData<TItems>;
};
export type UserSettingsPageProps = {
userSettings: App.Data.User;
can: App.Data.UserPermissions;
displayableRoles: Array<App.Data.Role>;
oauthApplicationLimit: number;
requestedUsername: string | null;
initialTab: App.Community.Enums.UserSettingsPageTab;
oauthApplications: Array<App.Data.OAuthClient>;
connectedOAuthApplications: Array<App.Data.ConnectedOAuthApplication>;
};
}
declare namespace App.Community.Enums {
export type AwardType = 'mastery' | 'achievement_unlocks_yield' | 'achievement_points_yield' | 'patreon_supporter' | 'certified_legend' | 'game_beaten' | 'event' | 'playtest' | 'media_contribution';
export type ClaimSetType = 'new_set' | 'revision';
export type ClaimSpecial = 'none' | 'own_revision' | 'free_rollout' | 'scheduled_release';
export type ClaimStatus = 'active' | 'complete' | 'dropped' | 'in_review';
export type ClaimType = 'primary' | 'collaboration';
export type CommentableType = 'achievement.comment' | 'trigger.ticket.comment' | 'forum-topic-comment' | 'game.comment' | 'game-hash.comment' | 'game-modification.comment' | 'leaderboard.comment' | 'achievement-set-claim.comment' | 'user.comment' | 'user-activity.comment' | 'user-moderation.comment';
export type GameActivitySnapshotType = 'trending' | 'popular';
export type MessageThreadTemplateKind = 'achievement-issue' | 'manual-unlock' | 'misclassification' | 'unwelcome-concept' | 'writing-error';
export type ModerationActionType = 'mute' | 'unmute' | 'ban' | 'unban' | 'unrank' | 'rerank';
export type ModerationReportableType = 'Comment' | 'DirectMessage' | 'ForumTopicComment' | 'UserProfile';
export type NewsCategory = 'achievement-set' | 'community' | 'events' | 'guide' | 'media' | 'site-release-notes' | 'technical';
export type RankType = 'hardcore' | 'casual' | 'retro_points';
export type SubscriptionSubjectType = 'ForumTopic' | 'UserWall' | 'GameWall' | 'Achievement' | 'Leaderboard' | 'GameTickets' | 'GameAchievements' | 'AchievementTicket' | 'GameScreenshotDecision' | 'AchievementSetRelease';
export type TicketAction = 'closed-mistaken' | 'resolved' | 'demoted' | 'not-enough-info' | 'no-reply-from-reporter' | 'wrong-rom' | 'network' | 'unable-to-reproduce' | 'unable-to-debug' | 'already-fixed' | 'emulator-problem' | 'covered-by-another-ticket' | 'closed-other' | 'request' | 'reopen';
export type TicketKind = 'logic' | 'unlock_request';
export type TicketResolution = 'fixed' | 'mistaken_report' | 'not_enough_information' | 'no_reply_from_reporter' | 'wrong_rom' | 'network_problems' | 'unable_to_reproduce' | 'unable_to_debug' | 'already_fixed' | 'emulator_problem' | 'covered_by_another_ticket' | 'demoted' | 'other';
export type TicketSignal = 'many-recent-unlocks' | 'earned-with-same-logic' | 'earned-after-report' | 'earned-after-logic-change' | 'no-recent-unlocks' | 'reporter-ticket-record';
export type TicketSignalVerdict = 'probably-not-defect' | 'probably-defect';
export type TicketState = 'closed' | 'open' | 'resolved' | 'request' | 'quarantined';
export type TicketType = 'did_not_cancel' | 'did_not_start' | 'did_not_submit' | 'did_not_trigger' | 'submitted_wrong_value' | 'triggered_at_wrong_time';
export type TrendingReason = 'new-set' | 'revised-set' | 'gaining-traction' | 'renewed-interest' | 'many-more-players' | 'more-players';
export type UserGameListType = 'achievement_set_request' | 'play' | 'develop';
export type UserRelationStatus = 'blocked' | 'not_following' | 'following';
export type UserSettingsPageTab = 'profile' | 'notifications' | 'account' | 'applications';
}
declare namespace App.Data {
export type AchievementSetClaimGroup = {
id: number;
users: Array<App.Data.User>;
game: App.Platform.Data.Game;
claimType: App.Community.Enums.ClaimType;
setType: App.Community.Enums.ClaimSetType;
status: App.Community.Enums.ClaimStatus;
created: string;
finished: string;
};
export type AuthorizeDevicePageProps = {
client: App.Data.OAuthClient;
scopes: Array<string>;
request: App.Data.DeviceAuthorizationRequest;
authToken: string;
};
export type ConnectedOAuthApplication = {
clientId: string;
name: string;
scopes: Array<any>;
connectedAt: string;
};
export type CreateForumTopicPageProps = {
forum: App.Data.Forum;
accessibleTeamAccounts: Array<App.Data.User> | null;
};
export type CurrentlyOnline = {
logEntries: Array<number>;
numCurrentPlayers: number;
allTimeHighPlayers: number;
allTimeHighDate: string | null;
};
export type DeviceAuthorizationRequest = {
userCode: string;
state: string | null;
};
export type DeviceCodeRequest = {
clientId: string | null;
};
export type EditForumTopicCommentPageProps = {
forumTopicComment: App.Data.ForumTopicComment;
};
export type EnterDeviceCodePageProps = {
request: App.Data.DeviceCodeRequest;
};
export type ForumCategory = {
id: number;
title: string;
description?: string;
orderColumn?: number;
};
export type Forum = {
id: number;
title: string;
description?: string;
orderColumn?: number;
category?: App.Data.ForumCategory;
};
export type ForumTopicComment = {
id: number;
body: string;
createdAt: string;
updatedAt: string | null;
editedAt: string | null;
user: App.Data.User | null;
isAuthorized: boolean;
isFromBlockedUser: boolean;
forumTopicId: number | null;
forumTopic?: App.Data.ForumTopic | null;
sentBy?: App.Data.User | null;
editedBy?: App.Data.User | null;
};
export type ForumTopic = {
id: number;
title: string;
createdAt: string;
forum?: App.Data.Forum | null;
requiredPermissions?: number | null;
lockedAt?: string | null;
pinnedAt?: string | null;
latestComment?: App.Data.ForumTopicComment | null;
commentCount24h?: number | null;
oldestComment24hId?: number | null;
commentCount7d?: number | null;
oldestComment7dId?: number | null;
user: App.Data.User | null;
};
export type News = {
id: number;
createdAt: string;
title: string;
lead: string | null;
body: string;
user: App.Data.User;
link: string | null;
imageAssetPath: string | null;
category: App.Community.Enums.NewsCategory | null;
publishAt: string | null;
unpublishAt: string | null;
pinnedAt: string | null;
};
export type OAuthAuthorizePageProps = {
client: App.Data.OAuthClient;
scopes: Array<string>;
request: App.Data.OAuthRequest;
authToken: string;
};
export type OAuthClientCredentials = {
id: string;
secret: string | null;
};
export type OAuthClient = {
id: string;
name: string;
redirectUris: Array<string>;
grantTypes: Array<string>;
revoked: boolean;
createdAt: string;
updatedAt: string;
confidential: boolean;
owner?: App.Data.User | null;
};
export type OAuthRequest = {
clientId: string;
redirectUri: string;
responseType: string;
scope: string | null;
state: string | null;
};
export type PaginatedData<TItems> = {
currentPage: number;
lastPage: number;
perPage: number;
total: number;
unfilteredTotal: number | null;
items: TItems[];
links: {firstPageUrl:string | null;lastPageUrl:string | null;previousPageUrl:string | null;nextPageUrl:string | null;};
};
export type Role = {
id: number;
name: string;
};
export type ShowForumTopicPageProps<TItems = App.Data.ForumTopicComment> = {
can: App.Data.UserPermissions;
dynamicEntities: App.Community.Data.ShortcodeDynamicEntities;
forumTopic: App.Data.ForumTopic;
isSubscribed: boolean;
paginatedForumTopicComments: App.Data.PaginatedData<TItems>;
metaDescription: string;
accessibleTeamAccounts: Array<App.Data.User> | null;
replyableTeamAccounts: Array<App.Data.User> | null;
};
export type StaticData = {
numGames: number;
numAchievements: number;
numHardcoreMasteryAwards: number;
numHardcoreGameBeatenAwards: number;
numRegisteredUsers: number;
numAwarded: number;
totalPointsEarned: number;
eventAotwForumId: number | null;
};
export type StaticGameAward = {
game: App.Platform.Data.Game;
user: App.Data.User;
awardedAt: string;
};
export type User = {
displayName: string;
avatarUrl: string;
apiKey?: string | null;
createdAt?: string | null;
deleteRequestedAt?: string | null;
deletedAt?: string | null;
displayableRoles?: Array<App.Data.Role> | null;
email?: string | null;
enableBetaFeatures?: boolean | null;
id?: number;
isBanned?: boolean;
isEmailVerified?: boolean;
isGone?: boolean;
isMuted?: boolean;
isNew?: boolean;
isTeamAccount?: boolean;
isUserWallActive?: boolean | null;
lastActivityAt?: string | null;
legacyPermissions?: number | null;
locale?: string | null;
motto?: string;
mutedUntil?: string | null;
playerPreferredMode?: App.Platform.Enums.PlayerPreferredMode;
points?: number;
pointsSoftcore?: number;
preferencesBitfield?: number | null;
richPresence?: string | null;
unreadMessages?: number | null;
username?: string | null;
visibleRole?: App.Data.Role | null;
preferences?: {isGloballyOptedOutOfSubsets:boolean;prefersAbsoluteDates:boolean;shouldAlwaysBypassContentWarnings:boolean;};
roles?: App.Models.UserRole[];
};
export type UserPermissions = {
authorizeForumTopicComments?: boolean;
claimTicket?: boolean;
createAchievementComments?: boolean;
createAchievementSetClaims?: boolean;
createForumTopicComments?: boolean;
createGameComments?: boolean;
createGameForumTopic?: boolean;
createGameScreenshot?: boolean;
createMessageThreads?: boolean;
createModerationReports?: boolean;
createOAuthClients?: boolean;
createTicket?: boolean;
createTicketAttachments?: boolean;
createTicketComments?: boolean;
createUserBetaFeedbackSubmission?: boolean;
createUsernameChangeRequest?: boolean;
deleteForumTopic?: boolean;
develop?: boolean;
lockForumTopic?: boolean;
manageAchievements?: boolean;
manageAchievementSetClaims?: boolean;
manageEmulators?: boolean;
manageEvents?: boolean;
manageForumTopicComments?: boolean;
manageForumTopics?: boolean;
manageGameHashes?: boolean;
manageGames?: boolean;
manageGameSets?: boolean;
manipulateApiKeys?: boolean;
manuallyAwardAchievements?: boolean;
quickEditAchievement?: boolean;
releaseTicketClaim?: boolean;
resetEntireAccount?: boolean;
reviewAchievementSetClaims?: boolean;
updateAchievementDescription?: boolean;
updateAchievementIsPromoted?: boolean;
updateAchievementPoints?: boolean;
updateAchievementTitle?: boolean;
updateAchievementType?: boolean;
updateAnyAchievementSetClaim?: boolean;
updateAvatar?: boolean;
updateGame?: boolean;
updateGameSet?: boolean;
updateForumTopic?: boolean;
updateMotto?: boolean;
viewAchievementLogic?: boolean;
viewAnyAchievementSetClaim?: boolean;
viewAnyAttachments?: boolean;
viewAnyOAuthClients?: boolean;
viewDeveloperInterest?: boolean;
viewTriageSignals?: boolean;
};
}
declare namespace App.Enums {
export type ClientSupportLevel = 0 | 1 | 2 | 3 | 4 | 5 | 6 | 7;
export type GameHashCompatibility = 'compatible' | 'incompatible' | 'untested' | 'patch-required';
export type OAuthScope = 'data:read' | 'follows:read' | 'game-lists:read';
export type PlayerGameActivityEventType = 'custom' | 'reset' | 'rich-presence' | 'ticket-created' | 'unlock';
export type PlayerGameActivitySessionType = 'player-session' | 'reconstructed' | 'manual-unlock' | 'ticket-created' | 'reset';
export type SetClaimChangeAction = 'create' | 'extend' | 'drop' | 'update';
export type UserOS = 'Android' | 'iOS' | 'Linux' | 'macOS' | 'Windows';
export type UserPreference = 0 | 1 | 2 | 3 | 4 | 5 | 6 | 7 | 8 | 9 | 10 | 11 | 12 | 13 | 14 | 15 | 16 | 17 | 18 | 19 | 20 | 21;
}
declare namespace App.Http.Data {
export type AchievementOfTheWeekProps = {
currentEventAchievement: App.Platform.Data.EventAchievement;
doesUserHaveUnlock: boolean;
};
export type DownloadsPageProps = {
allEmulators: Array<App.Platform.Data.Emulator>;
allPlatforms: Array<App.Platform.Data.Platform>;
allSystems: Array<App.Platform.Data.System>;
allTools: Array<App.Platform.Data.Emulator>;
topSystemIds: Array<number>;
popularEmulatorsBySystem: number[][];
userDetectedPlatformId: number | null;
userSelectedSystemId: number | null;
can: App.Data.UserPermissions;
};
export type HomePageProps<TItems = App.Community.Data.ActivePlayer> = {
staticData: App.Data.StaticData;
achievementOfTheWeek: App.Http.Data.AchievementOfTheWeekProps | null;
mostRecentGameMastered: App.Data.StaticGameAward | null;
mostRecentGameBeaten: App.Data.StaticGameAward | null;
recentNews: Array<App.Data.News>;
completedClaims: Array<App.Data.AchievementSetClaimGroup>;
currentlyOnline: App.Data.CurrentlyOnline;
activePlayers: App.Data.PaginatedData<TItems>;
trendingGameSnapshots: Array<App.Community.Data.GameActivitySnapshot>;
popularGameSnapshots: Array<App.Community.Data.GameActivitySnapshot>;
newClaims: Array<App.Data.AchievementSetClaimGroup>;
recentForumPosts: Array<App.Data.ForumTopic>;
persistedActivePlayersSearch: string | null;
userCurrentGame: App.Platform.Data.Game | null;
userCurrentGameMinutesAgo: number | null;
hasSiteReleaseNotes: boolean;
hasUnreadSiteReleaseNote: boolean;
deferredSiteReleaseNotes: Array<App.Data.News>;
};
export type SearchPageProps = {
initialQuery: string;
initialScope: string;
initialPage: number;
};
}
declare namespace App.Models {
export type UserRole = 'root' | 'administrator' | 'release-manager' | 'game-hash-manager' | 'dev-compliance' | 'quality-assurance' | 'code-reviewer' | 'developer' | 'developer-junior' | 'artist' | 'writer' | 'game-editor' | 'play-tester' | 'moderator' | 'forum-manager' | 'ticket-manager' | 'manual-unlocker' | 'news-manager' | 'event-manager' | 'playtest-manager' | 'set-designer' | 'media-editor' | 'cheat-investigator' | 'founder' | 'engineer' | 'team-account' | 'community-manager' | 'supporter';
}
declare namespace App.Platform.Data {
export type AchievementChangelogEntry = {
type: App.Platform.Enums.AchievementChangelogEntryType;
createdAt: string;
user: App.Data.User | null;
fieldChanges: Array<App.Platform.Data.ChangelogFieldChange>;
count: number;
triggerVersion: number | null;
};
export type Achievement = {
badgeLockedUrl: string;
badgeUnlockedUrl: string;
id: number;
title: string;
createdAt?: string;
description?: string;
decorator?: string | null;
developer?: App.Data.User;
embedUrl?: string | null;
isPromoted?: boolean;
game?: App.Platform.Data.Game;
groupId?: number | null;
numUnresolvedTickets?: number;
orderColumn?: number;
points?: number;
pointsWeighted?: number;
type?: 'progression' | 'win_condition' | 'missable' | null;
unlockedAt?: string;
unlockedHardcoreAt?: string;
unlockHardcorePercentage?: string;
unlockPercentage?: string;
unlocksHardcore?: number;
unlocksTotal?: number;
activeMaintainer?: App.Data.User | null;
modifiedAt?: string | null;
};
export type AchievementRecentUnlock = {
user: App.Data.User;
unlockedAt: string;
isHardcore: boolean;
};
export type AchievementSetClaim = {
id: number;
user?: App.Data.User;
game?: App.Platform.Data.Game;
claimType?: App.Community.Enums.ClaimType;
setType?: App.Community.Enums.ClaimSetType;
status?: App.Community.Enums.ClaimStatus;
createdAt?: string;
finishedAt?: string;
userLastPlayedAt?: string | null;
extensionsCount?: number;
minutesActive?: number;
minutesLeft?: number;
isCompletable?: boolean;
isDroppable?: boolean;
isExtendable?: boolean;
canMarkReleaseScheduled?: boolean;
};
export type AchievementSet = {
id: number;
achievementsFirstPublishedAt?: string | null;
achievementsPublished: number;
achievementsUnpublished: number;
imageAssetPathUrl: string;
medianTimeToComplete?: number;
medianTimeToCompleteHardcore?: number;
playersHardcore: number;
playersTotal: number;
pointsTotal: number;
pointsWeighted: number;
timesCompleted?: number;
timesCompletedHardcore?: number;
createdAt: string | null;
updatedAt: string | null;
achievements: Array<App.Platform.Data.Achievement>;
achievementGroups?: Array<App.Platform.Data.AchievementSetGroup>;
ungroupedBadgeUrl: string | null;
};
export type AchievementSetGroup = {
id: number;
label: string;
orderColumn: number;
achievementCount: number;
badgeUrl: string | null;
};
export type AchievementShowPageProps = {
achievement: App.Platform.Data.Achievement;
can: App.Data.UserPermissions;
isSubscribedToComments: boolean;
numComments: number;
recentVisibleComments: Array<App.Community.Data.Comment>;
backingGame: App.Platform.Data.Game | null;
gameAchievementSet: App.Platform.Data.GameAchievementSet | null;
changelog: Array<App.Platform.Data.AchievementChangelogEntry>;
proximityAchievements: Array<App.Platform.Data.Achievement> | null;
promotedAchievementCount: number;
recentUnlocks?: Array<App.Platform.Data.AchievementRecentUnlock>;
initialTab: App.Platform.Enums.AchievementPageTab;
eventAchievement: App.Platform.Data.EventAchievement | null;
isEventGame: boolean;
isMasteryBadgeLostOnReset: boolean;
areAllAchievementsOnePoint: boolean;
};
export type ActiveEventAchievement = {
achievementId: number;
eventId: number;
eventTitle: string;
activeUntil: string | null;
userUnlocked: boolean;
};
export type AggregateAchievementSetCredits = {
achievementsAuthors: Array<App.Platform.Data.UserCredits>;
achievementsMaintainers: Array<App.Platform.Data.UserCredits>;
achievementsArtwork: Array<App.Platform.Data.UserCredits>;
achievementsDesign: Array<App.Platform.Data.UserCredits>;
achievementSetArtwork: Array<App.Platform.Data.UserCredits>;
achievementSetBanner: Array<App.Platform.Data.UserCredits>;
achievementsLogic: Array<App.Platform.Data.UserCredits>;
achievementsTesting: Array<App.Platform.Data.UserCredits>;
achievementsWriting: Array<App.Platform.Data.UserCredits>;
hashCompatibilityTesting: Array<App.Platform.Data.UserCredits>;
};
export type Attachment = {
id: number;
kind: App.Platform.Enums.AttachmentKind;
fileName: string;
sizeBytes: number;
uploader: App.Data.User | null;
createdAt: string;
emulator: App.Platform.Data.Emulator | null;
emulatorVersion: string | null;
emulatorCore: string | null;
canDelete: boolean;
};
export type AttachmentRules = {
maxFileSizeBytes: number;
maxFiles: number;
uploadUrlLifetimeMinutes: number;
fileNamePatterns: Array<string>;
batterySaveFileNamePatterns: Array<string>;
archiveFileNamePatterns: Array<string>;
};
export type AwardEarner = {
user: App.Data.User;
dateEarned: string;
};
export type ChangelogFieldChange = {
oldValue: string | null;
newValue: string | null;
};
export type CreateAchievementTicketPageProps = {
achievement: App.Platform.Data.Achievement;
can: App.Data.UserPermissions;
emulators: Array<App.Platform.Data.Emulator>;
gameHashes: Array<App.Platform.Data.GameHash>;
attachmentRules: App.Platform.Data.AttachmentRules;
savSaveStateAttachmentRules: App.Platform.Data.AttachmentRules;
savSaveStateEmulatorIds: Array<number>;
rapFileEmulatorIds: Array<number>;
sessions: Array<App.Platform.Data.TicketCreationSession>;
selectedMode: number | null;
didLogicChangeSinceLastPlayed: boolean;
};
export type DeveloperInterestPageProps = {
game: App.Platform.Data.Game;
developers: Array<App.Data.User>;
};
export type Emulator = {
id: number;
name: string;
canDebugTriggers: boolean | null;
originalName?: string | null;
hasOfficialSupport?: boolean | null;
websiteUrl?: string | null;
documentationUrl?: string | null;
sourceUrl?: string | null;
downloadUrl?: string | null;
downloadX64Url?: string | null;
downloads?: Array<App.Platform.Data.EmulatorDownload> | null;
platforms?: Array<App.Platform.Data.Platform> | null;
systems?: Array<App.Platform.Data.System> | null;
};
export type EmulatorDownload = {
id: number;
label: string | null;
url: string;
platformId: number;
};
export type EventAchievement = {
achievement?: App.Platform.Data.Achievement;
sourceAchievement?: App.Platform.Data.Achievement | null;
event?: App.Platform.Data.Event;
activeFrom?: string;
activeThrough?: string;
activeUntil?: string;
isObfuscated: boolean;
};
export type EventAward = {
id: number;
eventId: number;
tierIndex: number;
label: string;
pointsRequired: number;
badgeUrl: string;
earnedAt: string | null;
badgeCount?: number;
};
export type EventAwardEarnersPageProps<TItems = App.Platform.Data.AwardEarner> = {
event: App.Platform.Data.Event;
eventAward: App.Platform.Data.EventAward;
paginatedUsers: App.Data.PaginatedData<TItems>;
};
export type Event = {
id: number;
activeFrom: string | null;
activeThrough: string | null;
activeUntil: string | null;
legacyGame?: App.Platform.Data.Game;
eventAchievements?: Array<App.Platform.Data.EventAchievement>;
eventAwards?: Array<App.Platform.Data.EventAward>;
state?: App.Platform.Enums.EventState;
};
export type EventShowPageProps = {
event: App.Platform.Data.Event;
can: App.Data.UserPermissions;
hubs: Array<App.Platform.Data.GameSet>;
breadcrumbs: Array<App.Platform.Data.GameSet>;
followedPlayerCompletions: Array<App.Platform.Data.FollowedPlayerCompletion>;
playerAchievementChartBuckets: Array<App.Platform.Data.PlayerAchievementChartBucket>;
numMasters: number;
topAchievers: Array<App.Platform.Data.GameTopAchiever>;
playerGame: App.Platform.Data.PlayerGame | null;
playerGameProgressionAwards: App.Platform.Data.PlayerGameProgressionAwards | null;
preferredEventAwardTier: number | null;
earnedEventAwardTier: number | null;
banner: App.Platform.Data.PageBanner;
};
export type FollowedPlayerCompletion = {
user: App.Data.User;
playerGame: App.Platform.Data.PlayerGame;
};
export type GameAchievementSet = {
id: number;
type: App.Platform.Enums.AchievementSetType;
title: string | null;
createdAt: string | null;
updatedAt: string | null;
achievementSet: App.Platform.Data.AchievementSet;
orderColumn: number;
};
export type GameClaimant = {
user: App.Data.User;
claimType: string;
};
export type Game = {
id: number;
title: string;
hasActiveOrInReviewClaims?: boolean;
isSubsetGame?: boolean;
lastUpdated?: string;
releasedAt?: string | null;
achievementsPublished?: number;
achievementsUnpublished?: number;
forumTopicId?: number;
medianTimeToBeat?: number;
medianTimeToBeatHardcore?: number;
numRequests?: number;
numUnresolvedTickets?: number;
numVisibleLeaderboards?: number;
playersHardcore?: number;
playersTotal?: number;
pointsTotal?: number;
pointsWeighted?: number;
releasedAtGranularity?: App.Platform.Enums.ReleasedAtGranularity | null;
badgeUrl?: string;
developer?: string;
genre?: string;
guideUrl?: string;
imageBoxArtUrl?: string;
imageIngameDimensions?: { width: number; height: number } | null;
imageIngameUrl?: string;
imageTitleDimensions?: { width: number; height: number } | null;
imageTitleUrl?: string;
publisher?: string;
system?: App.Platform.Data.System;
timesBeaten?: number;
timesBeatenHardcore?: number;
banner?: App.Platform.Data.PageBanner;
claimants?: Array<App.Platform.Data.GameClaimant>;
gameAchievementSets?: Array<App.Platform.Data.GameAchievementSet>;
releases?: Array<App.Platform.Data.GameRelease>;
};
export type GameHash = {
id: number;
md5: string;
name: string | null;
labels?: Array<App.Platform.Data.GameHashLabel>;
patchUrl?: string | null;
source?: string | null;
isMultiDisc?: boolean;
};
export type GameHashLabel = {
label: string;
imgSrc: string | null;
};
export type GameHashesPageProps = {
game: App.Platform.Data.Game;
hashes: Array<App.Platform.Data.GameHash>;
incompatibleHashes: Array<App.Platform.Data.GameHash>;
untestedHashes: Array<App.Platform.Data.GameHash>;
patchRequiredHashes: Array<App.Platform.Data.GameHash>;
can: App.Data.UserPermissions;
targetAchievementSet: App.Platform.Data.GameAchievementSet | null;
};
export type GameListEntry = {
game: App.Platform.Data.Game;
playerGame: App.Platform.Data.PlayerGame | null;
isInBacklog: boolean | null;
gameListStats: App.Platform.Data.GameListEntryStats | null;
};
export type GameListEntryStats = {
coreSetMedianTimeToCompleteHardcore: number;
coreSetPlayersHardcore: number;
coreSetTimesCompletedHardcore: number;
};
export type GameListPageProps<TItems = App.Platform.Data.GameListEntry> = {
paginatedGameListEntries: App.Data.PaginatedData<TItems>;
filterableSystemOptions: Array<App.Platform.Data.System>;
can: App.Data.UserPermissions;
persistenceCookieName: string;
persistedViewPreferences: Record<string, any> | null;
defaultDesktopPageSize: number;
targetUser: App.Data.User | null;
userRequestInfo: App.Platform.Data.UserSetRequestInfo | null;
};
export type GamePageClaimData = {
numUnresolvedTickets: number;
userClaim: App.Platform.Data.AchievementSetClaim | null;
isSoleAuthor: boolean;
wouldBeCollaboration: boolean;
wouldBeRevision: boolean;
};
export type GameRecentPlayer = {
isActive: boolean;
user: App.Data.User;
richPresence: string;
richPresenceUpdatedAt: string;
achievementsUnlocked: number;
achievementsUnlockedCasual: number;
achievementsUnlockedHardcore: number;
points: number;
pointsHardcore: number;
highestAward?: App.Platform.Data.PlayerBadge | null;
};
export type GameRelease = {
id: number;
releasedAt: string | null;
releasedAtGranularity: App.Platform.Enums.ReleasedAtGranularity | null;
title: string;
region: App.Platform.Enums.GameReleaseRegion | null;
isCanonicalGameTitle: boolean;
};
export type GameScreenshot = {
id: number;
type: App.Platform.Enums.ScreenshotType;
width: number;
height: number;
originalUrl: string;
smWebpUrl: string;
mdWebpUrl: string;
lgWebpUrl: string;
placeholderUrl: string;
thumbnailUrl: string;
};
export type GameSet = {
id: number;
type: App.Platform.Enums.GameSetType;
title: string | null;
badgeUrl: string | null;
gameCount: number;
isEventHub?: boolean;
linkCount: number;
updatedAt: string;
forumTopicId?: number | null;
game?: App.Platform.Data.Game;
gameId?: number | null;
hasMatureContent?: boolean;
};
export type GameSetRequestData = {
hasUserRequestedSet: boolean;
totalRequests: number;
userRequestsRemaining: number;
};
export type GameShowPageProps = {
aggregateCredits: App.Platform.Data.AggregateAchievementSetCredits;
backingGame: App.Platform.Data.Game;
can: App.Data.UserPermissions;
claimData: App.Platform.Data.GamePageClaimData | null;
game: App.Platform.Data.Game;
achievementSetClaims: Array<App.Platform.Data.AchievementSetClaim>;
hasMatureContent: boolean;
hubs: Array<App.Platform.Data.GameSet>;
defaultSort: App.Platform.Enums.GamePageListSort;
initialSort: App.Platform.Enums.GamePageListSort;
initialView: App.Platform.Enums.GamePageListView;
isLockedOnlyFilterEnabled: boolean;
isMissableOnlyFilterEnabled: boolean;
isOnWantToDevList: boolean;
isOnWantToPlayList: boolean;
isRichPresenceExpanded: boolean;
isSubscribedToAchievementComments: boolean;
isSubscribedToComments: boolean;
isSubscribedToTickets: boolean;
isViewingPublishedAchievements: boolean;
followedPlayerCompletions: Array<App.Platform.Data.FollowedPlayerCompletion>;
playerAchievementChartBuckets: Array<App.Platform.Data.PlayerAchievementChartBucket>;
featuredLeaderboards?: Array<App.Platform.Data.Leaderboard>;
allLeaderboards?: Array<App.Platform.Data.Leaderboard>;
numComments: number;
numCompatibleHashes: number;
numInterestedDevelopers: number | null;
numLeaderboards: number;
numMasters: number;
numOpenTickets: number;
screenshots: Array<App.Platform.Data.GameScreenshot>;
recentPlayers: Array<App.Platform.Data.GameRecentPlayer>;
recentVisibleComments: Array<App.Community.Data.Comment>;
similarGames: Array<App.Platform.Data.Game>;
topAchievers: Array<App.Platform.Data.GameTopAchiever>;
playerGame: App.Platform.Data.PlayerGame | null;
playerGameProgressionAwards: App.Platform.Data.PlayerGameProgressionAwards | null;
playerAchievementSets: Array<App.Platform.Data.PlayerAchievementSet>;
bannerPreference: App.Platform.Enums.GameBannerPreference;
selectableGameAchievementSets: Array<App.Platform.Data.GameAchievementSet>;
seriesHub: App.Platform.Data.SeriesHub | null;
setRequestData: App.Platform.Data.GameSetRequestData | null;
banner: App.Platform.Data.PageBanner | null;
targetAchievementSetId: number | null;
targetAchievementSetPlayersTotal: number | null;
targetAchievementSetPlayersHardcore: number | null;
userGameAchievementSetPreferences: Record<number, App.Platform.Data.UserGameAchievementSetPreference>;
activeEventAchievements?: Array<App.Platform.Data.ActiveEventAchievement>;
screenshotUploadStatuses?: { [key: string]: App.Platform.Data.ScreenshotUploadTypeStatus };
screenshotUploadConsistency?: App.Platform.Data.ScreenshotUploadConsistency | null;
screenshotUploadPendingCount?: number;
screenshotUploadUserSubmissions?: Array<App.Platform.Data.GameScreenshot> | null;
};
export type GameSuggestPageProps<TItems = App.Platform.Data.GameSuggestionEntry> = {
paginatedGameListEntries: App.Data.PaginatedData<TItems>;
sourceGame: App.Platform.Data.Game | null;
defaultDesktopPageSize: number;
};
export type GameSuggestionContext = {
relatedGame: App.Platform.Data.Game | null;
relatedGameSet: App.Platform.Data.GameSet | null;
sourceGameKind: App.Platform.Services.GameSuggestions.Enums.SourceGameKind | null;
relatedAuthor: App.Data.User | null;
};
export type GameSuggestionEntry = {
suggestionReason: App.Platform.Enums.GameSuggestionReason;
suggestionContext: App.Platform.Data.GameSuggestionContext | null;
game: App.Platform.Data.Game;
playerGame: App.Platform.Data.PlayerGame | null;
isInBacklog: boolean | null;
gameListStats: App.Platform.Data.GameListEntryStats | null;
};
export type GameTopAchiever = {
userDisplayName: string;
userAvatarUrl: string;
achievementsUnlockedHardcore: number;
pointsHardcore: number;
lastUnlockHardcoreAt: string;
beatenHardcoreAt: string | null;
};
export type GameTopAchieversPageProps<TItems = App.Platform.Data.RankedGameTopAchiever> = {
game: App.Platform.Data.Game;
paginatedUsers: App.Data.PaginatedData<TItems>;
};
export type HubPageProps<TItems = App.Platform.Data.GameListEntry> = {
hub: App.Platform.Data.GameSet;
paginatedGameListEntries: App.Data.PaginatedData<TItems>;
filterableSystemOptions: Array<App.Platform.Data.System>;
can: App.Data.UserPermissions;
breadcrumbs: Array<App.Platform.Data.GameSet>;
relatedHubs: Array<App.Platform.Data.GameSet>;
persistenceCookieName: string;
persistedViewPreferences: Record<string, any> | null;
defaultDesktopPageSize: number;
};
export type Leaderboard = {
description?: string;
format?: string | null;
game?: App.Platform.Data.Game;
id: number;
orderColumn?: number;
title: string;
topEntry?: App.Platform.Data.LeaderboardEntry | null;
userEntry?: App.Platform.Data.LeaderboardEntry | null;
rankAsc?: boolean | null;
state?: App.Platform.Enums.LeaderboardState | null;
developer?: App.Data.User | null;
};
export type LeaderboardEntry = {
id: number;
score?: number;
formattedScore?: string;
createdAt?: string;
user?: App.Data.User | null;
rank?: number | null;
};
export type PageBanner = {
mobileSmWebp: string | null;
mobileSmAvif: string | null;
mobileMdWebp: string | null;
mobileMdAvif: string | null;
desktopMdWebp: string | null;
desktopMdAvif: string | null;
desktopLgWebp: string | null;
desktopLgAvif: string | null;
desktopXlWebp: string | null;
desktopXlAvif: string | null;
mobilePlaceholder: string | null;
desktopPlaceholder: string | null;
leftEdgeColor: string | null;
rightEdgeColor: string | null;
isFallback: boolean;
};
export type ParsedUserAgent = {
client: string;
clientVersion: string;
os: string | null;
integrationVersion: string | null;
extra: Array<any> | null;
clientVariation: string | null;
};
export type Platform = {
id: number;
name: string;
executionEnvironment: App.Platform.Enums.PlatformExecutionEnvironment | null;
orderColumn: number;
};
export type PlayerAchievementChartBucket = {
start: number;
end: number;
casual: number;
hardcore: number;
};
export type PlayerAchievementSet = {
completedAt: string | null;
completedHardcoreAt: string | null;
timeTaken?: number | null;
timeTakenHardcore?: number | null;
};
export type PlayerBadge = {
awardType: App.Community.Enums.AwardType;
awardKey: number;
awardTier: number;
awardDate: string;
};
export type PlayerGameActivity = {
summarizedActivity: App.Platform.Data.PlayerGameActivitySummary;
sessions: Array<App.Platform.Data.PlayerGameActivitySession>;
clientBreakdown: Array<App.Platform.Data.PlayerGameClientBreakdown>;
};
export type PlayerGameActivityEvent = {
type: App.Enums.PlayerGameActivityEventType;
description: string | null;
header: string | null;
when: string | null;
id: number | null;
hardcore: boolean | null;
achievement: App.Platform.Data.Achievement | null;
unlocker: App.Data.User | null;
hardcoreLater: boolean | null;
};
export type PlayerGameActivityPageProps = {
player: App.Data.User;
game: App.Platform.Data.Game;
playerGame: App.Platform.Data.PlayerGame | null;
activity: App.Platform.Data.PlayerGameActivity;
};
export type PlayerGameActivitySession = {
type: App.Enums.PlayerGameActivitySessionType;
startTime: string;
endTime: string;
duration: number;
userAgent: string | null;
parsedUserAgent: App.Platform.Data.ParsedUserAgent | null;
gameHash: App.Platform.Data.GameHash | null;
events: Array<App.Platform.Data.PlayerGameActivityEvent>;
};
export type PlayerGameActivitySummary = {
achievementPlaytime: number;
achievementSessionCount: number;
generatedSessionAdjustment: number;
totalUnlockTime: number;
totalPlaytime: number;
};
export type PlayerGameClientBreakdown = {
clientIdentifier: string;
agents: Array<any>;
duration: number;
durationPercentage: number;
};
export type PlayerGame = {
achievementsUnlocked: number | null;
achievementsUnlockedHardcore: number | null;
achievementsUnlockedCasual: number | null;
beatenAt: string | null;
beatenHardcoreAt: string | null;
completedAt: string | null;
completedHardcoreAt: string | null;
points: number | null;
pointsHardcore: number | null;
playtimeTotal?: number | null;
lastPlayedAt?: string | null;
timeToBeat?: number | null;
timeToBeatHardcore?: number | null;
highestAward?: App.Platform.Data.PlayerBadge | null;
};
export type PlayerGameProgressionAwards = {
beatenCasual: App.Platform.Data.PlayerBadge | null;
beatenHardcore: App.Platform.Data.PlayerBadge | null;
completed: App.Platform.Data.PlayerBadge | null;
mastered: App.Platform.Data.PlayerBadge | null;
};
export type RankedGameTopAchiever = {
rank: number;
user: App.Data.User;
score: number;
badge: App.Platform.Data.PlayerBadge | null;
};
export type ReportAchievementIssuePageProps = {
achievement: App.Platform.Data.Achievement;
hasSession: boolean;
ticketType: App.Community.Enums.TicketType;
extra: string | null;
can: App.Data.UserPermissions;
ticketBlockReason: App.Platform.Enums.TicketCreationBlockReason | null;
hasCasualUnlockFromRestrictedClient: boolean;
};
export type ScreenshotUploadConsistency = {
existingResolutions: Array<{ width: number; height: number }>;
canonicalResolution?: string;
};
export type ScreenshotUploadTypeStatus = {
count: number;
hasResolutionIssues: boolean;
};
export type SeriesHub = {
hub: App.Platform.Data.GameSet;
totalGameCount: number;
gamesWithAchievementsCount: number;
achievementsPublished: number;
pointsTotal: number;
};
export type System = {
id: number;
name: string;
active?: boolean;
hasAnalogTvOutput?: boolean;
iconUrl?: string;
manufacturer?: string;
nameFull?: string;
nameShort?: string;
screenshotResolutions?: Array<{ width: number; height: number }> | null;
supportsUpscaledScreenshots?: boolean;
};
export type SystemGameListPageProps<TItems = App.Platform.Data.GameListEntry> = {
system: App.Platform.Data.System;
paginatedGameListEntries: App.Data.PaginatedData<TItems>;
can: App.Data.UserPermissions;
persistenceCookieName: string;
persistedViewPreferences: Record<string, any> | null;
defaultDesktopPageSize: number;
};
export type TicketAlreadyFixedEvidence = {
reporterSessionStartedAt: string;
logicChangedAt: string;
coveringTicketId: number | null;
};
export type TicketChangelogEntry = {
type: App.Platform.Enums.TicketChangelogEntryType;
createdAt: string;
user: App.Data.User | null;
resolution: App.Community.Enums.TicketResolution | null;
};
export type TicketCreationSession = {
id: number;
lastPlayedAt: string | null;
isUnlockSession: boolean;
emulator: string | null;
emulatorVersion: string | null;
emulatorCore: string | null;
gameHashId: number | null;
isHardcore: boolean | null;
};
export type Ticket = {
id: number;
ticketableType: App.Platform.Enums.TicketableType;
state?: App.Community.Enums.TicketState;
ticketable?: App.Platform.Data.Achievement | App.Platform.Data.Leaderboard | App.Platform.Data.Game;
};
export type TicketInboxPageProps = {
sections: Array<App.Platform.Data.TicketInboxSection>;
attentionCount: number;
sectionLimit: number;
user: App.Data.User;
can: App.Data.UserPermissions;
};
export type TicketInboxSection = {
kind: App.Platform.Enums.TicketInboxSectionKind;
count: number;
tickets: Array<App.Platform.Data.TicketListEntry>;
};
export type TicketListEntry = {
id: number;
state: App.Community.Enums.TicketState;
kind: App.Community.Enums.TicketKind;
type: App.Community.Enums.TicketType | null;
hardcore: boolean | null;
createdAt: string;
resolvedAt: string | null;
resolution: App.Community.Enums.TicketResolution | null;
ticketableType: App.Platform.Enums.TicketableType;
ticketableId: number;
ticketableTitle: string;
ticketableBadgeUrl: string | null;
game: App.Platform.Data.Game;
assignee: App.Data.User | null;
isClaimed: boolean;
reporter: App.Data.User | null;
resolver: App.Data.User | null;
emulator: App.Platform.Data.Emulator | null;
emulatorVersion: string | null;
emulatorCore: string | null;
gameHash: App.Platform.Data.GameHash | null;
signals?: App.Platform.Data.TicketSignals | null;
attachmentKinds?: Array<App.Platform.Enums.AttachmentKind> | null;
};
export type TicketListFilter = {
kind: App.Platform.Enums.TicketListFilterKind;
values: string[];
valueLabels: Record<string, string>;
isFreeText: boolean;
};
export type TicketListGrouping = {
field: App.Platform.Enums.TicketListGroupField;
counts: Record<string, number>;
isFirstGroupContinued: boolean;
};
export type TicketListPageProps = {
scope: App.Platform.Enums.TicketListScope;
paginatedTickets: App.Data.PaginatedData<App.Platform.Data.TicketListEntry>;
stateCounts: App.Platform.Data.TicketListStateCounts;
availableFilters: Array<App.Platform.Data.TicketListFilter>;
facetCounts: Record<string, Record<string, number>>;
defaultStatusFilter: App.Platform.Enums.TicketListStatusFilter;
defaultSortParam: App.Platform.Enums.TicketListSortField | `-${App.Platform.Enums.TicketListSortField}`;
groupFields: Array<App.Platform.Enums.TicketListGroupField>;
hasStatusFilter: boolean;
persistenceCookieName: string;
can: App.Data.UserPermissions;
persistedViewPreferences: Record<string, any> | null;
grouping: App.Platform.Data.TicketListGrouping | null;
game: App.Platform.Data.Game | null;
achievement: App.Platform.Data.Achievement | null;
user: App.Data.User | null;
};
export type TicketListStateCounts = {
unresolved: number;
open: number;
request: number;
resolved: number;
closed: number;
quarantined: number;
all: number;
};
export type TicketNoLongerAProblemPageProps = {
ticketableTitle: string;
gameTitle: string;
canClose: boolean;
closeUrl: string;
};
export type TicketRelatedEntry = {
id: number;
state: App.Community.Enums.TicketState;
resolution: App.Community.Enums.TicketResolution | null;
createdAt: string;
ticketableTitle: string;
reporter?: App.Data.User | null;
};
export type TicketReporterRecord = {
finishedCount: number;
fixedCount: number;
};
export type TicketReporterUnlock = {
unlockedAt: string;
isHardcore: boolean;
unlocker: App.Data.User | null;
};
export type TicketShowPageProps = {
ticket: App.Platform.Data.TicketListEntry;
achievement: App.Platform.Data.Achievement | null;
leaderboard: App.Platform.Data.Leaderboard | null;
ticketableDescription: string;
maintainer: App.Data.User | null;
isViewerReporter: boolean;
shouldOfferManualUnlock: boolean;
can: App.Data.UserPermissions;
relatedTickets: Array<App.Platform.Data.TicketRelatedEntry>;
siblingUnresolvedTicketCount: number;
siblingResolvedTicketCount: number;
reporterGameTickets: Array<App.Platform.Data.TicketRelatedEntry>;
otherReporterGameTickets?: Array<App.Platform.Data.TicketRelatedEntry>;
reporterUnlock: App.Platform.Data.TicketReporterUnlock | null;
unlocksSinceReported: number | null;
recentOtherHashUnlockCount: number | null;
logicChangedAfterReportAt: string | null;
alreadyFixedEvidence: App.Platform.Data.TicketAlreadyFixedEvidence | null;
reportedTriggerVersion: number | null;
currentTriggerVersion: number | null;
reporterLeaderboardEntry: App.Platform.Data.LeaderboardEntry | null;
leaderboardEntryCount: number | null;
reportBody: string | null;
comments: Array<App.Community.Data.Comment>;
changelog: Array<App.Platform.Data.TicketChangelogEntry>;
attachments: Array<App.Platform.Data.Attachment>;
attachmentRules: App.Platform.Data.AttachmentRules;
shouldAskForRapFile: boolean;
allowedTicketActions: Array<App.Community.Enums.TicketAction>;
hasReporterHistoryAccess: boolean;
autoCloseAt: string | null;
claimExpiresAt: string | null;
reporterActivity?: App.Platform.Data.PlayerGameActivity | null;
};
export type TicketSignalAccuracy = {
ticketCount: number;
correctCount: number;
};
export type TicketSignals = {
verdict: App.Community.Enums.TicketSignalVerdict;
kinds: Array<App.Community.Enums.TicketSignal>;
unlockCount: number;
windowStartedAt: string;
hasRecentLogicChange: boolean;
reporterEarnedAt: string | null;
reporterRecord: App.Platform.Data.TicketReporterRecord | null;
accuracy: App.Platform.Data.TicketSignalAccuracy | null;
};
export type UserCredits = {
displayName: string;
avatarUrl: string;
count: number;
dateCredited: string | null;
isGone?: boolean;
};
export type UserGameAchievementSetPreference = {
gameAchievementSetId: number;
optedIn: boolean;
};
export type UserSetRequestInfo = {
total: number;
used: number;
remaining: number;
pointsForNext: number;
};
}
declare namespace App.Platform.Enums {
export type AchievementAuthorTask = 'artwork' | 'design' | 'logic' | 'writing';
export type AchievementChangelogEntryType = 'created' | 'deleted' | 'restored' | 'edited' | 'promoted' | 'demoted' | 'description-updated' | 'title-updated' | 'points-changed' | 'badge-updated' | 'embed-url-updated' | 'logic-updated' | 'moved-to-different-game' | 'type-set' | 'type-changed' | 'type-removed';
export type AchievementPageTab = 'changelog' | 'comments' | 'tips' | 'unlocks';
export type AchievementSetAuthorTask = 'artwork' | 'banner' | 'testing';
export type AchievementSetType = 'core' | 'bonus' | 'challenge' | 'specialty' | 'exclusive' | 'will_be_bonus' | 'will_be_specialty' | 'will_be_challenge';
export type AttachmentKind = 'save_state' | 'battery_save' | 'archive';
export type EventState = 'active' | 'concluded' | 'evergreen';
export type GameBadgeAttribution = 'live' | 'backfill_audit_log' | 'backfill_comment_heuristic' | 'backfill_current_canonical' | 'backfill_forum_comment';
export type GamePageListSort = 'normal' | 'displayOrder' | '-displayOrder' | 'wonBy' | '-wonBy' | 'points' | '-points' | 'title' | '-title' | 'type' | '-type' | 'rank' | '-rank';
export type GamePageListView = 'achievements' | 'leaderboards';
export type UnlockMode = 0 | 1;
export type GameBannerPreference = 'compact' | 'normal' | 'expanded';
export type GameListProgressFilterValue = 'unstarted' | 'unfinished' | 'gte_beaten_softcore' | 'gte_beaten_hardcore' | 'eq_beaten_softcore' | 'eq_beaten_hardcore' | 'gte_completed' | 'eq_completed' | 'eq_mastered' | 'revised' | 'neq_mastered';
export type GameListSetTypeFilterValue = 'all' | 'only-games' | 'only-subsets';
export type GameListSortField = 'achievementsPublished' | 'beatRatio' | 'hasActiveOrInReviewClaims' | 'lastUpdated' | 'masteryRatio' | 'medianTimeToBeatHardcore' | 'medianTimeToMasterHardcore' | 'numRequests' | 'numUnresolvedTickets' | 'numVisibleLeaderboards' | 'playersTotal' | 'pointsTotal' | 'progress' | 'releasedAt' | 'retroRatio' | 'system' | 'title';
export type GameReleaseRegion = 'as' | 'au' | 'br' | 'ch' | 'eu' | 'jp' | 'kr' | 'nz' | 'na' | 'worldwide' | 'other';
export type GameScreenshotRejectionReason = 'wrong_game' | 'poor_quality' | 'duplicate' | 'incorrect_type' | 'wrong_resolution' | 'missing_matching_companion' | 'manually_resized' | 'spoiler' | 'inappropriate_content' | 'other';
export type GameScreenshotStatus = 'approved' | 'pending' | 'rejected' | 'replaced';
export type GameSetRolePermission = 'view' | 'update';
export type GameSetType = 'hub' | 'similar-games';
export type GameSuggestionReason = 'common-players' | 'random' | 'revised' | 'shared-author' | 'shared-hub' | 'similar-game' | 'want-to-play';
export type GlobalRankingMode = 'hardcore' | 'casual';
export type GlobalRankingSortField = 'points' | 'points_weighted' | 'achievements_unlocked' | 'awards_count';
export type GlobalRankingWindow = 'daily' | 'weekly' | 'alltime';
export type LeaderboardState = 'active' | 'disabled' | 'unpromoted';
export type PlatformExecutionEnvironment = 'desktop' | 'mobile' | 'console' | 'single_board' | 'original_hardware' | 'embedded' | 'web';
export type PlayerPreferredMode = 'casual' | 'hardcore' | 'mixed';
export type PlayerProgressResetType = 'account' | 'achievement' | 'achievement_set' | 'game';
export type PlayerStatRankingKind = 'retail_beaten' | 'homebrew_beaten' | 'hacks_beaten' | 'all_beaten';
export type ReleasedAtGranularity = 'day' | 'month' | 'year';
export type ScreenshotReviewDecision = 'primary' | 'primary_keep_gallery' | 'gallery' | 'reject';
export type ScreenshotType = 'title' | 'ingame' | 'completion';
export type TicketChangelogEntryType = 'resolved' | 'closed' | 'requested' | 'returned' | 'approved' | 'reopened' | 'reminded' | 'reporter-unlocked' | 'claimed' | 'claim-released' | 'claim-expired';
export type TicketCreationBlockReason = 'no_play_session';
export type TicketInboxSectionKind = 'toResolve' | 'awaitingYourFeedback' | 'awaitingReporter' | 'subscribedByYou' | 'reportedByYou' | 'resolvedByYou';
export type TicketListFilterKind = 'type' | 'mode' | 'publishedStatus' | 'developerType' | 'developer' | 'reporter' | 'resolution' | 'signal' | 'attachment' | 'system' | 'emulator' | 'core';
export type TicketListGroupField = 'none' | 'game' | 'ticketable';
export type TicketListScope = 'all' | 'game' | 'achievement' | 'assignedTo' | 'reportedBy' | 'subscribedBy' | 'awaitingReporter' | 'resolvedBy';
export type TicketListSortField = 'createdAt' | 'state' | 'resolvedAt';
export type TicketListStatusFilter = 'all' | 'unresolved' | 'open' | 'request' | 'resolved' | 'closed' | 'quarantined';
export type TicketableType = 'achievement' | 'leaderboard' | 'game.rich-presence';
export type TriggerableType = 'achievement' | 'leaderboard' | 'game';
}
declare namespace App.Platform.Services.GameSuggestions.Enums {
export type SourceGameKind = 'beaten' | 'mastered' | 'want-to-play';
}
