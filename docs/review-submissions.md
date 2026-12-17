# Review submissions

## Create an action

```mermaid
flowchart TD
    A["POST /v1/review_submissions/{review_submission}/actions"] --> B{"Authenticated?"}
    B -- No --> U["401 Unauthorized"]
    B -- Yes --> C{"is_admin === 1?"}
    C -- No --> U
    C -- Yes --> D{"Submission exists?"}
    D -- No --> N["404 Not Found"]
    D -- Yes --> E{"Valid action type?"}
    E -- No --> V["422 Unprocessable Content"]
    E -- Yes --> J["Record action as review_committee_admin"]
    J --> K["201 Created<br/>data: new action"]
```

`POST /v1/review_submissions/{review_submission}/actions`

Requires an authenticated user with `is_admin === 1`.
The admin does not need to be a wiki manager.

Send a JSON body with a `type` of `submitted`, `review_started`, `approved`,
`rejected`, or `cancelled`. The server records the authenticated user as the
actor with the `review_committee_admin` role.

The endpoint returns HTTP 201 with `success: true` and the new action in `data`.
An invalid or missing type returns 422. A missing submission returns 404.
Unauthenticated users and non-admins receive 401.

Any different action type can follow any current action. The endpoint does not
validate transition order apart from actions of the same type are rejected.

### Create an action using `curl`

Extract a valid laravel token from the `laravel_token` cookie in a logged in browser.

```bash
LARAVEL_TOKEN=thevalueofthetoken
curl --insecure -X POST 'https://www.wbaas.dev/api/v1/review_submissions/1/actions' \
    -H "Cookie: laravel_token=$LARAVEL_TOKEN" \
    -H "Content-Type: application/json" \
    -d '{"type": "review_started"}' | jq
```
