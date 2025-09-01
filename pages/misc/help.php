<?php
require_once __DIR__ . '/../../includes/helpers.php';
require_once __DIR__ . '/../../includes/header.php';
?>
<div class="container bg-dark p-5">
    <div>

        <h3>Help</h3><hr><br>
        <div class="mb-3 mt-3">
            <label class="form-label">Companies</label><br>
            <span class="text-secondary">
                A Company is an entity that your clients work under. Client A and Client B might work for XYZ Promotions, while Client C works for QRS Productions. One of the first things you would do is create the overall company of your clients. Then, later, you can begin linking them to it as Clients. If you disable a Company, all of its Users (Clients) can longer place new orders in the system. Company names and numberrs must be unique.
            </span>
        </div>
        <div class="mb-3 mt-3">
            <label class="form-label">Users</label><br>
            <span class="text-secondary">
                A User is anyone who can log into the application and do some work. A BYP employee. A client. Before someone can be a client in a company, they have to be a user in the system. If you disable a User in the system. that person can no longer log into the system. Usernames and Emails must be unique.
            </span>
        </div>
        <div class="mb-3 mt-3">
            <label class="form-label">Clients</label><br>
            <span class="text-secondary">
                When a User is to be assigned to a Company, that link is called a Client. At that point, the User can log into the system and begin placing orders etc. If you disable a Client, that person can no longer place new orders in the system.
            </span>
        </div>
        <div class="mb-3 mt-3">
            <label class="form-label">Artists</label><br>
            <span class="text-secondary">
                An Artist is an single entertainment entity that can be added to a Tour. It can be an Individual or a Band. Multiple Artists can be added to a Tour. Artist name must be unique.
            </span>
        </div>
        <div class="mb-3 mt-3">
            <label class="form-label">Tours</label><br>
            <span class="text-secondary">
                A Tour is an event that can consist of one or more artists. If its a combined event, such as a Comedy Tour, its tour name could be the name "ABC Comedy Tour" and it could have multiple Artists (comedians) added to it. Any Artists that are considered headliners can be marked as headliners on the Tour. Tour names must be unique. If we need to change it so that the Tour name and the Artists enforce uniqueness, we can make that change. As of now, ABC Comedy Tour can only be added to the system once, and any Artists that change would be changed on that Tour. It could impact reference to the older headliners in past event dates. This could present a problem if you have rotating headliner Artists in differing markets.
            </span>
        </div>
    </div>

</div>
