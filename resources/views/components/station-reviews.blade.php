@props(['station'])

<section class="card my-4" data-station-reviews data-station-id="{{ $station->id }}">
    <div class="card-header">
        <h5 class="mb-1">Reviews and ratings</h5>
        <div class="text-warning" aria-label="Average rating">
            <span class="js-review-stars" aria-hidden="true"></span>
            <span class="js-review-average text-body">Loading ratings…</span>
            <span class="js-review-count text-muted"></span>
        </div>
    </div>
    <div class="card-body">
        <div class="js-review-list mb-4" aria-live="polite">Loading reviews…</div>

        <form class="js-review-form">
            <h6>Write a review</h6>
            <label for="review-rating-{{ $station->id }}" class="form-label">Rating</label>
            <select id="review-rating-{{ $station->id }}" name="rating" class="form-select mb-3" required>
                <option value="">Choose a rating</option>
                @foreach(range(5, 1) as $rating)
                    <option value="{{ $rating }}">{{ $rating }} {{ $rating === 1 ? 'star' : 'stars' }}</option>
                @endforeach
            </select>
            <label for="review-comment-{{ $station->id }}" class="form-label">Comment</label>
            <textarea id="review-comment-{{ $station->id }}" name="comment" class="form-control mb-3" rows="4" maxlength="5000"></textarea>
            <button type="submit" class="btn btn-primary">Submit review</button>
            <p class="js-review-message mt-2 mb-0" role="status"></p>
        </form>
    </div>
</section>

@once
    <script>
        (() => {
            const starsFor = (rating) => {
                const rounded = Math.round(Number(rating) || 0);
                return '\u2605'.repeat(rounded) + '\u2606'.repeat(5 - rounded);
            };

            const initializeReviews = async (section) => {
                const stationId = section.dataset.stationId;
                const baseUrl = `/api/v1/stations/${stationId}/reviews`;
                const average = section.querySelector('.js-review-average');
                const stars = section.querySelector('.js-review-stars');
                const count = section.querySelector('.js-review-count');
                const list = section.querySelector('.js-review-list');
                const message = section.querySelector('.js-review-message');
                const form = section.querySelector('.js-review-form');

                const loadReviews = async () => {
                    const response = await fetch(`${baseUrl}?per_page=20`, { headers: { Accept: 'application/json' } });
                    const result = await response.json();
                    if (!response.ok || !result.success) {
                        throw new Error(result.message || 'Unable to load reviews.');
                    }

                    const data = result.data;
                    average.textContent = Number(data.rating_average).toFixed(1);
                    stars.textContent = starsFor(data.rating_average);
                    count.textContent = `(${data.rating_count} ${data.rating_count === 1 ? 'review' : 'reviews'})`;
                    list.replaceChildren();

                    if (!data.reviews.data.length) {
                        list.textContent = 'No reviews yet.';
                        return;
                    }

                    data.reviews.data.forEach((review) => {
                        const item = document.createElement('article');
                        item.className = 'border-bottom py-3';
                        const heading = document.createElement('div');
                        heading.className = 'd-flex justify-content-between';
                        const name = document.createElement('strong');
                        name.textContent = review.user.full_name;
                        const rating = document.createElement('span');
                        rating.className = 'text-warning';
                        rating.textContent = starsFor(review.rating);
                        heading.append(name, rating);
                        item.append(heading);

                        if (review.comment) {
                            const comment = document.createElement('p');
                            comment.className = 'mb-0 mt-2';
                            comment.textContent = review.comment;
                            item.append(comment);
                        }
                        list.append(item);
                    });
                };

                try {
                    await loadReviews();
                } catch (error) {
                    list.textContent = error.message;
                }

                form.addEventListener('submit', async (event) => {
                    event.preventDefault();
                    message.textContent = '';
                    const token = window.ecarApiToken;
                    if (!token) {
                        message.textContent = 'Sign in to submit a review.';
                        return;
                    }

                    const data = new FormData(form);
                    const submit = form.querySelector('button[type="submit"]');
                    submit.disabled = true;
                    try {
                        const response = await fetch(baseUrl, {
                            method: 'POST',
                            headers: {
                                Accept: 'application/json',
                                Authorization: `Bearer ${token}`,
                                'Content-Type': 'application/json',
                            },
                            body: JSON.stringify({
                                rating: Number(data.get('rating')),
                                comment: data.get('comment') || null,
                            }),
                        });
                        const result = await response.json();
                        if (!response.ok || !result.success) {
                            throw new Error(result.message || Object.values(result.errors || {}).flat().join(' ') || 'Unable to submit review.');
                        }

                        form.reset();
                        message.textContent = 'Your review has been saved.';
                        await loadReviews();
                    } catch (error) {
                        message.textContent = error.message;
                    } finally {
                        submit.disabled = false;
                    }
                });
            };

            const initializeAllReviews = () => {
                document.querySelectorAll('[data-station-reviews]:not([data-ready])').forEach((section) => {
                    section.dataset.ready = 'true';
                    initializeReviews(section);
                });
            };
            if (document.readyState === 'loading') {
                document.addEventListener('DOMContentLoaded', initializeAllReviews, { once: true });
            } else {
                initializeAllReviews();
            }
        })();
    </script>
@endonce
