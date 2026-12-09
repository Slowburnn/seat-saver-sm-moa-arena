# Seat Saver — PHP + JavaScript architecture

## Runtime model

Seat Saver runs with PHP's built-in server and uses a **PHP session** as a small, per-browser persistence layer. The browser UI is plain JavaScript; it reads current state from `api.php` and sends intent-based actions back to the PHP API. This makes the project self-contained, straightforward to demonstrate, and easy to replace with database storage later.

| Layer | File | Responsibility |
| --- | --- | --- |
| Presentation | `index.php`, `assets/styles.css` | Semantic dashboard shell and visual theater operations interface. |
| Browser client | `assets/app.js` | Renders seats, capacity metrics, observer events, messages, and invokes the API through `fetch`. |
| PHP state/API | `api.php` | Initializes the seating model, enforces state transitions, applies grace-period releases, and emits notifications. |
| Browser persistence | PHP session | Retains the 40-seat house state, virtual show clock, and observer event trail during the active session. |

## API contract

`GET api.php` returns the current state. `POST api.php` accepts a JSON object containing one of the following actions:

| Action | Required field | Result |
| --- | --- | --- |
| `reserve` | `seatId` | Transitions an available seat to reserved and emits `seat:reserved`. |
| `check_in` | `seatId` | Transitions a reserved seat to checked in and emits `seat:checked_in`. |
| `release` | `seatId` | Returns a reserved seat to available and emits `seat:released`. |
| `start_show` | None | Arms the ten-minute reservation grace period and emits `show:started`. |
| `advance_clock` | None | Advances virtual time by ten minutes and releases unconfirmed reservations when due. |
| `reset` | None | Restores the house to its initial empty state. |

Every valid state transition appends an observer event and follows it with `capacity:updated` when capacity changes.
