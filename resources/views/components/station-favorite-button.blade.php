@props(['station', 'isFavorite' => false])

<button
    type="button"
    class="btn btn-outline-danger js-station-favorite"
    data-status-endpoint="{{ route('api.v1.stations.favorite.show', $station) }}"
    data-endpoint="{{ route('api.v1.stations.favorite.toggle', $station) }}"
    aria-pressed="{{ $isFavorite ? 'true' : 'false' }}"
    aria-label="{{ $isFavorite ? 'Remove station from favorites' : 'Add station to favorites' }}"
>
    <span class="js-favorite-icon" aria-hidden="true">{{ $isFavorite ? '♥' : '♡' }}</span>
    <span class="js-favorite-label">{{ $isFavorite ? 'Favorited' : 'Add to favorites' }}</span>
</button>
<span class="visually-hidden js-favorite-message" aria-live="polite"></span>

@once
    <script>
        (() => {
            const initializeFavorites = () => {
                document.querySelectorAll('.js-station-favorite:not([data-ready])').forEach((button) => {
                    button.dataset.ready = 'true';
                    const message = button.parentElement.querySelector('.js-favorite-message');
                    const token = window.ecarApiToken;
                    if (token) {
                        fetch(button.dataset.statusEndpoint, {
                            headers: { Accept: 'application/json', Authorization: `Bearer ${token}` },
                        }).then(async (response) => {
                            const result = await response.json();
                            if (!response.ok || !result.success) throw new Error(result.message || 'Unable to load favorite state.');
                            const favorite = result.data.is_favorite;
                            button.setAttribute('aria-pressed', String(favorite));
                            button.setAttribute('aria-label', favorite ? 'Remove station from favorites' : 'Add station to favorites');
                            button.querySelector('.js-favorite-icon').textContent = favorite ? '♥' : '♡';
                            button.querySelector('.js-favorite-label').textContent = favorite ? 'Favorited' : 'Add to favorites';
                        }).catch((error) => { message.textContent = error.message; });
                    }

                    button.addEventListener('click', async () => {
                        if (!window.ecarApiToken) {
                            message.textContent = 'Sign in to manage favorites.';
                            return;
                        }

                        button.disabled = true;
                        try {
                            const response = await fetch(button.dataset.endpoint, {
                                method: 'POST',
                                headers: {
                                    Accept: 'application/json',
                                    Authorization: `Bearer ${window.ecarApiToken}`,
                                },
                            });
                            const result = await response.json();
                            if (!response.ok || !result.success) {
                                throw new Error(result.message || 'Unable to update this favorite.');
                            }

                            const favorite = result.data.is_favorite;
                            button.setAttribute('aria-pressed', String(favorite));
                            button.setAttribute('aria-label', favorite ? 'Remove station from favorites' : 'Add station to favorites');
                            button.querySelector('.js-favorite-icon').textContent = favorite ? '♥' : '♡';
                            button.querySelector('.js-favorite-label').textContent = favorite ? 'Favorited' : 'Add to favorites';
                            message.textContent = favorite ? 'Station added to favorites.' : 'Station removed from favorites.';
                        } catch (error) {
                            message.textContent = error.message;
                        } finally {
                            button.disabled = false;
                        }
                    });
                });
            };
            if (document.readyState === 'loading') {
                document.addEventListener('DOMContentLoaded', initializeFavorites, { once: true });
            } else {
                initializeFavorites();
            }
        })();
    </script>
@endonce
