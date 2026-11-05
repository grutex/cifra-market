// Flag: ESQUENTA[?]
window.revelarFlag = async function revelarFlag() {
  try {
    const response = await fetch('/api/challenges/arquivo-key', {
      headers: { Accept: 'application/json' },
      credentials: 'same-origin',
      cache: 'no-store'
    });
    const payload = await response.json();
    if (!response.ok || !payload.ok || typeof payload.data?.flag !== 'string') {
      throw new Error(payload.message || 'Não foi possível revelar a flag.');
    }
    console.log(payload.data.flag);
    return payload.data.flag;
  } catch (error) {
    console.error('Não foi possível revelar a flag:', error.message);
    return null;
  }
};
