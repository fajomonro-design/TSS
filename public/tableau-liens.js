const board = document.querySelector('.tc-board');
if (board) {
    const svgNS = 'http://www.w3.org/2000/svg';
    const draw = () => {
        board.querySelector('svg')?.remove();
        const origin = board.getBoundingClientRect();
        const svg = document.createElementNS(svgNS, 'svg');
        svg.setAttribute('width', board.offsetWidth);
        svg.setAttribute('height', board.offsetHeight);
        svg.setAttribute('aria-hidden', 'true');
        for (const slot of board.querySelectorAll('[data-source]')) {
            const from = document.getElementById('tc-match-' + slot.dataset.source).getBoundingClientRect();
            const to = slot.closest('article').getBoundingClientRect();
            const x = from.right - origin.left;
            const y = from.top + from.height / 2 - origin.top;
            const target = slot.getBoundingClientRect();
            const end = to.left - origin.left;
            const path = document.createElementNS(svgNS, 'path');
            path.setAttribute('d', 'M '+x+' '+y+' H '+(end-20)+' V '+(target.top+target.height/2-origin.top)+' H '+end);
            path.setAttribute('fill', 'none');
            path.setAttribute('stroke', '#73917d');
            svg.append(path);
        }
        board.prepend(svg);
    };
    new ResizeObserver(draw).observe(board);
    board.addEventListener('toggle', draw, true);
}
