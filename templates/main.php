<?php

/**
 * SPDX-FileCopyrightText: 2026 Smart Duplicates contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

// The core layout already renders <div id="content">. The Vue app mounts on
// that element, so this template must stay empty. A second #content would
// break the app navigation and content bounds.
