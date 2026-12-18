(() => {
    const search = document.getElementById('eventSearch');
    const type = document.getElementById('eventType');
    const cards = Array.from(document.querySelectorAll('.event-card'));
    const applyFilters = () => {
        const query = (search?.value || '').trim().toLocaleLowerCase('ru');
        const selectedType = type?.value || '';
        cards.forEach(card => {
            const matchesText = (card.dataset.search || '').includes(query);
            const matchesType = !selectedType || card.dataset.type === selectedType;
            card.hidden = !(matchesText && matchesType);
        });
    };
    search?.addEventListener('input', applyFilters);
    type?.addEventListener('change', applyFilters);
})();
document.getElementById('subscribeForm')?.addEventListener('submit', async function(e) {
    e.preventDefault();
    let formData = new FormData(this);
    let response = await fetch('index.php', { method: 'POST', headers: {'X-Requested-With': 'XMLHttpRequest'}, body: formData });
    let result = await response.json();
    let msgDiv = document.getElementById('subMsg');
    if(result.success) { 
        msgDiv.textContent = result.message; msgDiv.className = 'subscribe-message is-success'; 
        this.reset();
        setTimeout(() => { msgDiv.textContent = ''; msgDiv.className = 'subscribe-message'; }, 3000);
    } else { 
        msgDiv.textContent = result.message; msgDiv.className = 'subscribe-message is-error';
    }
});
