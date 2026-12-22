# Changelog

All notable changes to `Laravel Api Resource` will be documented in this file

## [2.6.1] - 2026-12-22

Security release: filter keys and operators are validated again.

### Fixed
- **Filters accepted any column.** `ValidateArrayKeys` had its check commented out, so `where`, `orWhere`,
  `whereIn`, `whereNotIn` and `whereJsonContains`/`whereJsonDoesntContain` filtered on every column of the table,
  `$hidden` ones included. A `$hidden` secret could be read back one prefix at a time with `where[secret][sw]=…`,
  also through a relation (`where[relation.secret]`, `whereRelation[relation][secret]`) or nested in `with`/`has`.
  The new `ValidateColumnKeys` rule accepts the same key shapes the scopes read (list entries, `$or`/`$and`
  groups, JSON paths, `relation.column`) and only fillable, non-hidden columns, also on the related model. On a
  morphTo relation the column must be fillable on every type stored in the table, as `hasMorph()` filters each.
- **A relation name could call any method of the model.** `with`, `whereRelation` and dotted `where`/`whereIn` keys
  call the named method to resolve the relation, so `with[save]=1` or `whereRelation[save][id]=1` ran
  `save()` on an empty model. The new `ValidateRelationKeys` rule only lets through relations the API exposes,
  for every segment of a dotted path and for the list form `with[]=…`, and checks the columns of `whereRelation`
  against the related model.
- **An unknown operator silently became `=`.** `MixedRule` checks the operator of a condition again
  (`where[name][like]=x` is now a 422), also for conditions inside a list entry or group and for
  every operator when a column has more than one.

### Changed
- `ValidateArrayKeys` has its key check back. `ApiRequestService::defaults()` no longer uses it.
- New `ApiModel::relatedModel()` and `ApiModel::isRelatedColumn()` resolve a dotted relation path without calling
  anything but exposed relations.

### Upgrading
- A model without `$fillable` (e.g. only `$guarded`) can no longer be filtered on its own columns; list them in
  `$fillable`. Filters on a column that is not fillable, or on a `$hidden` one, now answer 422.
- A relation method without a relation return type (e.g. `public function queues()`) is not exposed, so `with`,
  `whereRelation` and `relation.column` filters on it answer 422; add the return type or list it in `$apiRelations`.

## [2.6.0] - 2026-12-22

Several operators on one column in a `where` condition are now all applied.

### Fixed
- **Only the first operator on a column was applied.**
  `where[created_at][gte]=2026-01-01&where[created_at][lt]=2027-01-01` silently
  ignored the `lt`. All operators on a column are now combined with `AND` in one
  group, also inside `$or`/`$and` groups. This applies to `where`, `orWhere` and
  `whereRelation`; on a relation the operators must match the same related
  record.

### Upgrade note
- Requests that already sent several operators on one column can return fewer
  results than before. Conditions with a single operator, a plain value, a list
  or `null` are unchanged.

## [2.5.0] - 2026-11-04

Laravel 13 support.

### Changed
- `composer.json` accepts `reedware/laravel-relation-joins` `^9.0` next to
  `^8.0`. v9 is the release that supports Laravel 13; it has no runtime changes
  to `leftJoinRelation()`, the only part this package uses. Laravel 11 and
  Laravel 12 below 12.55 keep resolving to v8.

## [2.4.4] - 2026-10-29

### Changed
- `composer.json` lists keywords, so the package is tagged and findable on
  Packagist. No code changes.

## [2.4.3] - 2026-10-29

Bugfix release: a list of values in a `where` condition no longer ends in a 500.

### Fixed
- **A `where`/`orWhere`/`whereRelation` condition with a list of values threw a
  `TypeError`.** `Extract::parseValue()` only accepts a string, so
  `where[status][in][]=a&where[status][in][]=b` crashed. A list is now applied
  as `whereIn()` with `eq`, `in` or no operator, and as `whereNotIn()` with
  `neq` or `nin`, also on relation columns. A list with any other operator, or
  a list that holds arrays, is a validation error (422).
- **`with[relation]=null` threw a `TypeError`.** `ScopeWith` passed the `null`
  on to `with()`/`load()`. A relation that is `null`, `false` or empty is now
  skipped, as is a `null` entry in a list of relations.
- **An unknown relation in `with` ended in a 500.** The keys of `with` are not
  validated, so `with[invoices][with][invoiceContact]=true` reached Eloquent
  and threw a `RelationNotFoundException`. `ScopeWith` now checks every
  requested relation, including each segment of a dotted one and nested ones,
  and answers an unknown relation with a validation error (422) naming it.

## [2.4.2] - 2026-10-13

Bugfix release: two filter paths that ended in a 500 now work.

### Fixed
- **A `where`/`orWhere` condition without a value threw a `TypeError`.**
  `Extract::operatorAndValue()` only accepted `string|array`, so `where[col]=`
  (turned into `null` by `ConvertEmptyStringsToNull`) or a `null` value from an
  in-process request crashed. A missing value is now read as the existing
  `'null'` marker, i.e. `whereNull()`. The type hints of
  `ScopeWhere::handleRelation()` and `ScopeWhereRelation::build()` accept it too.
- **Relation introspection failed on related models without `HasApi`.**
  `ApiModel::relations()` called `definedRelations()`, which only exists on the
  trait, so a related model without it threw a `BadMethodCallException`. It now
  falls back to the same return-type reflection.

## [2.4.1] - 2026-10-09

Bugfix release: ordering by a one-of-many relation column no longer duplicates
parent rows.

### Fixed
- **`ScopeOrder` fanned out on one-of-many relations.** A relation built with
  `latestOfMany()`, `oldestOfMany()` or `ofMany()` is a `HasOne`/`MorphOne`, so
  it fell through to the `leftJoinRelation()` fallback. That join matches on the
  foreign key alone and ignores the aggregate that picks the single row, so every
  related record produced a parent row: in a real data set, ordering 15.592
  clients by `latestTimesheet.created_at` returned 95.400 rows and broke
  pagination. These relations now take the same correlated-subquery path as
  `HasMany`/`MorphMany`. Plain to-one relations (`BelongsTo`, a `HasOne` without
  an aggregate) keep using the join, which is exact and cheaper.

  Note: the subquery orders by the sorted column itself, so it reads the
  `MAX`/`MIN` of that column rather than the row the aggregate selects. For a
  relation whose aggregate is on another column (`latestOfMany()` defaults to
  `MAX(id)`) the sorted value can differ from the displayed one when the two
  columns do not run in the same order.

## [2.4.0] - 2026-08-03

Backwards-compatible release: adds grouped `where` conditions for null-safe
filters. Existing `where`/`orWhere` usage is unchanged.

### Added
- **Grouped `where` conditions via the `$or` / `$and` sentinel keys.** A group is
  attached to the surrounding query with the current boolean and its
  sub-conditions are combined with the group's own boolean; groups may be nested.
  This enables null-safe filters such as
  `where[$or][0][col][neq]=true & where[$or][1][col]=null` →
  `AND (col != ? OR col IS NULL)`. Works on plain columns and JSON paths
  (`custom_fields->key`).

### Fixed
- `ScopeWhere` now passes the surrounding boolean to `whereNull()`/`whereNotNull()`,
  so a `'column': 'null'` condition inside an `$or` group (or an `orWhere`) is
  combined with `OR` instead of always `AND`.

## [2.3.0] - 2026-07-29

Backwards-compatible release: runtime performance improvements, correctness fixes
for relation ordering and policies, and one new opt-in config option. **No code or
config changes are required to upgrade** — the new option defaults to the existing
behavior.

### Performance
- `ApiModel` now memoizes `fillable()`/`relations()` in a process-static cache on
  top of the existing cache store, removing repeated cache-store round-trips within
  a request (and, under Octane, across requests in the same worker).
- `ApiRequestService::defaults()` is now memoized per model + configured `api.limit`,
  so the validation rule set is no longer rebuilt on every request.
- `ScopeSearch` resolves the fillable list once per request instead of once per
  search field.

### Added
- New `search.lower` config option (default `true`). On databases whose columns
  already use a case-insensitive collation (e.g. MySQL `*_ci`), set it to `false`
  to drop the per-row `LOWER()` wrapping in search — results stay identical, with
  less work on large scans. Keep it `true` on case-sensitive collations (MySQL
  `*_bin`) and on PostgreSQL, where `LIKE` is case-sensitive.

### Fixed
- **Ordering by a relation column** (`orderBy=relation.column`):
  - To-one relations now use a `LEFT JOIN` instead of an `INNER JOIN`, so parent
    rows without a related record are no longer silently dropped.
  - To-many relations (`hasMany`/`morphMany`) are now ordered via a correlated
    subquery, preventing duplicate parent rows and incorrect pagination totals
    caused by join fan-out.
  - Ordering by a `morphTo` column is now safely ignored instead of producing an
    invalid/ambiguous query.
- `ApiPolicyService::defaults()` no longer throws on public/unauthenticated
  endpoints when there is no authenticated user; it returns an all-`false` ability
  map instead.
- `whereJsonContains` / `whereJsonDoesntContain` now support the list/array form
  (`whereJsonContains[0][column]=...`), which was previously silently ignored.
- `whereIn` / `whereNotIn` now qualify the column with the table name, avoiding
  "ambiguous column" errors when the query also contains a join.
