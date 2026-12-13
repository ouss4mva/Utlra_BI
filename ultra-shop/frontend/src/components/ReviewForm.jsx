import { useState } from 'react';
import { api } from '../api/client.js';
import Alert from './Alert.jsx';

const MAX = 1000;

/**
 * Avis sur un produit reçu : note de 1 à 5 et commentaire facultatif (1000 caractères).
 * POST /api/v1/account/reviews : une nouvelle soumission met à jour l'avis existant (pré-rempli ici).
 * Le commentaire est affiché par React, donc toujours échappé.
 */
export default function ReviewForm({ productId, productName, review = null, onSaved, compact = false }) {
    const [rating, setRating] = useState(review?.rating ?? 0);
    const [comment, setComment] = useState(review?.comment ?? '');
    const [saved, setSaved] = useState(review);
    const [errors, setErrors] = useState({});
    const [message, setMessage] = useState(null);
    const [sending, setSending] = useState(false);
    const idPrefix = `review-${productId}`;

    async function submit(event) {
        event.preventDefault();
        setSending(true);
        setErrors({});
        setMessage(null);
        try {
            const data = await api('/account/reviews', { method: 'POST', body: { product_id: productId, rating, comment } });
            setSaved(data.review);
            setMessage({ type: 'success', text: data.result === 'created' ? 'Thank you, your review is published.' : 'Your review has been updated.' });
            onSaved?.(data.review);
        } catch (err) {
            setErrors(err.fields || {});
            setMessage({ type: 'error', text: err.status === 422 ? 'Please correct the highlighted fields.' : err.message });
        } finally {
            setSending(false);
        }
    }

    return (
        <form className={`review-form${compact ? ' review-form-compact' : ''}`} onSubmit={submit} noValidate>
            <fieldset className="rating-input" aria-describedby={errors.rating ? `${idPrefix}-rating-error` : undefined}>
                <legend>{saved ? 'Your review' : 'Rate'}{productName ? <> of <strong>{productName}</strong></> : null}</legend>
                {[1, 2, 3, 4, 5].map((n) => (
                    <label key={n} className={n <= rating ? 'is-on' : ''} title={`${n} star${n > 1 ? 's' : ''}`}>
                        <input type="radio" name={`${idPrefix}-rating`} value={n} checked={rating === n} onChange={() => setRating(n)} />
                        <span aria-hidden="true">★</span>
                        <span className="visually-hidden">{n} star{n > 1 ? 's' : ''}</span>
                    </label>
                ))}
            </fieldset>
            {errors.rating && <p className="field-error" id={`${idPrefix}-rating-error`}>{errors.rating}</p>}

            <div className="field">
                <label htmlFor={`${idPrefix}-comment`}>Comment <span className="hint">(optional, {comment.length}/{MAX})</span></label>
                <textarea
                    id={`${idPrefix}-comment`} rows={compact ? 2 : 4} maxLength={MAX} value={comment}
                    onChange={(e) => setComment(e.target.value)}
                    aria-invalid={errors.comment ? 'true' : undefined}
                    aria-describedby={errors.comment ? `${idPrefix}-comment-error` : undefined}
                />
                {errors.comment && <p className="field-error" id={`${idPrefix}-comment-error`}>{errors.comment}</p>}
            </div>
            <button type="submit" className="button button-small" disabled={sending || rating === 0}>
                {sending ? 'Saving…' : saved ? 'Update review' : 'Publish review'}
            </button>
            {message && <Alert type={message.type}>{message.text}</Alert>}
        </form>
    );
}
