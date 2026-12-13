<?php

declare(strict_types=1);

return [
	'routes' => [
		['name' => 'Page#index', 'url' => '/', 'verb' => 'GET'],
		['name' => 'Api#dashboard', 'url' => '/api/dashboard', 'verb' => 'GET'],
		['name' => 'Api#scanStatus', 'url' => '/api/scan/status', 'verb' => 'GET'],
		['name' => 'Api#startScan', 'url' => '/api/scan/start', 'verb' => 'POST'],
		['name' => 'Api#pauseScan', 'url' => '/api/scan/pause', 'verb' => 'POST'],
		['name' => 'Api#resumeScan', 'url' => '/api/scan/resume', 'verb' => 'POST'],
		['name' => 'Api#groups', 'url' => '/api/groups', 'verb' => 'GET'],
		['name' => 'Api#group', 'url' => '/api/groups/{id}', 'verb' => 'GET'],
		['name' => 'Api#ignoreGroup', 'url' => '/api/groups/{id}/ignore', 'verb' => 'POST'],
		['name' => 'Api#keepAll', 'url' => '/api/groups/{id}/keep-all', 'verb' => 'POST'],
		['name' => 'Api#setRecommended', 'url' => '/api/groups/{id}/recommended', 'verb' => 'POST'],
		['name' => 'Api#reportFalsePositive', 'url' => '/api/groups/{id}/report', 'verb' => 'POST'],
		['name' => 'Api#undoDecision', 'url' => '/api/decisions/{id}/undo', 'verb' => 'POST'],
		['name' => 'Api#cleanup', 'url' => '/api/cleanup', 'verb' => 'POST'],
		['name' => 'Api#cleanupDryRun', 'url' => '/api/cleanup/dry-run', 'verb' => 'POST'],
		['name' => 'Api#cleanupAll', 'url' => '/api/cleanup-all', 'verb' => 'POST'],
		['name' => 'Api#mergeMetadata', 'url' => '/api/groups/{id}/merge-metadata', 'verb' => 'POST'],
		['name' => 'Api#imagePreview', 'url' => '/api/images/{imageId}/preview', 'verb' => 'GET'],
		['name' => 'Api#userSettings', 'url' => '/api/settings/user', 'verb' => 'GET'],
		['name' => 'Api#saveUserSettings', 'url' => '/api/settings/user', 'verb' => 'POST'],
		['name' => 'Api#protectedFolders', 'url' => '/api/protected-folders', 'verb' => 'GET'],
		['name' => 'Api#addProtectedFolder', 'url' => '/api/protected-folders', 'verb' => 'POST'],
		['name' => 'Api#deleteProtectedFolder', 'url' => '/api/protected-folders/{id}', 'verb' => 'DELETE'],
		['name' => 'AdminApi#getConfig', 'url' => '/api/admin/config', 'verb' => 'GET'],
		['name' => 'AdminApi#saveConfig', 'url' => '/api/admin/config', 'verb' => 'POST'],
		['name' => 'AdminApi#resetIndex', 'url' => '/api/admin/reset-index', 'verb' => 'POST'],
	],
];
