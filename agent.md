# Unolo-inspired field operations backend

We maintain Laravel 12 REST APIs under `/api/v1` using Sanctum and Eloquent. The frontend team owns web and mobile UI. Backend APIs only. Do not develop admin UI or modify views, assets or web routes. Use free services or local calculations. Never introduce paid services.

## Work one module at a time

1. Read [the backlog](unolo_feature_overview.md). Confirm the selected module, actors, permissions and acceptance criteria. A backlog entry alone does not start development.
2. Inspect routes, migrations, models and existing behavior. Identify gaps before adding endpoints. Keep changes within the selected module and its required dependencies.
3. Implement the agreed API and feature tests. Preserve existing contracts or document any agreed breaking changes.
4. Run focused tests and the regression suite against an isolated test database. Exercise the documented cURL flow with disposable records. Check success, invalid input, missing authentication, unauthorized access, missing records and relevant state transitions.
5. Update [the frontend guide](FRONTEND_API.md) with screen, action, endpoint, permissions, fields, outcomes and cURL only. Never include real credentials or frontend implementation code.
6. Keep [backend documentation](BACKEND_DOCUMENTATION.md), the [Postman collection](postman/Unolo.postman_collection.json), its local environment and runner instructions aligned with each module. Keep manual writes outside the default runner.
7. Record test results and unresolved issues in the backlog. Keep unverified work open. Wait for the user's testing and acceptance before starting another module.

## Recommendations

- Start with employee identity and team access. Decide whether accounts belong to separate companies before defining manager visibility.
- Use policies for record access and apply the same visibility rules to lists and related records. Test with two unrelated employees.
- Define how disabling an account affects existing tokens. Keep employee status and login eligibility consistent.
- Use transactions for linked user and employee changes. Test rollback and duplicate employee codes.

## Location lookups

- Keep the Geoapify key on the server. Use HTTP fakes for automated tests and keep Postman folder 19 manual because live lookups consume credits.
- Preserve the original device coordinates for attendance and visit checks. Reverse geocoding may return a nearby address. Keep tracking and check-ins independent of provider availability.
- See [backend configuration](BACKEND_DOCUMENTATION.md#geoapify-address-lookup) and [frontend contracts](FRONTEND_API.md#location-picker-and-current-address).
