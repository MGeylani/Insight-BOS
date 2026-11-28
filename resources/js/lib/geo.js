// The device position for a check-in/out (asked only at that moment). Resolves to {} when unavailable or refused.
export function currentPosition(timeout = 8000) {
    return new Promise((resolve) => {
        if (!navigator.geolocation) return resolve({});
        navigator.geolocation.getCurrentPosition(
            (p) => resolve({ lat: p.coords.latitude, lng: p.coords.longitude, accuracy: Math.round(p.coords.accuracy) }),
            () => resolve({}),
            { enableHighAccuracy: true, timeout, maximumAge: 60000 },
        );
    });
}

export const mapLink = (g) => `https://www.google.com/maps?q=${g.lat},${g.lng}`;

// Accepts "33.51, 36.29" or a Google Maps link (…@33.51,36.29,… or ?q=33.51,36.29).
export function parseCoords(text) {
    const m = String(text ?? '').match(/(-?\d{1,2}\.\d+)\s*,\s*(-?\d{1,3}\.\d+)/);
    return m ? { lat: Number(m[1]), lng: Number(m[2]) } : null;
}
