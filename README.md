# Mlýn Social Feed Curator

A small companion plugin for Social Feed Gallery 5.x. It leaves Instagram authentication, fetching, caching, and rendering to Social Feed Gallery and only controls which media items are returned to its frontend.

## Modes

- **Newest posts**: returns the newest configured number of posts.
- **Selected posts only**: returns selected posts in the saved drag order. If
  none of the selected posts are available, it safely falls back to newest.
- **Selected first, then newest**: returns selected posts in the saved order,
  then fills remaining slots with the newest unselected posts.

The integration applies only to the chosen Instagram account and only to the first page of its user-media feed. Pagination is disabled for that curated response.

## Block editor

The **Mlýn social feed** block wraps the configured Social Feed Gallery feed
in a native dynamic block. Its output remains server-rendered by Social Feed
Gallery, so authentication, caching, and frontend behavior stay with the
provider plugin.

## Programmatic customization

Override stored settings:

```php
add_filter(
	'mlyn_social_feed_curator_settings',
	function ( array $settings ): array {
		$settings['mode'] = 'pinned';
		$settings['selected_ids'] = array( '123', '456' );
		return $settings;
	}
);
```

Override the final list of media items:

```php
add_filter(
	'mlyn_social_feed_curator_media',
	function ( array $curated, array $available, array $settings, WP_REST_Request $request ): array {
		return $curated;
	},
	10,
	4
);
```

## Compatibility

The plugin currently enables curation for Social Feed Gallery versions `>= 5.0.0` and `< 6.0.0`. It fails safely and shows an administrator notice outside that range because Social Feed Gallery does not expose an official media-response filter.
