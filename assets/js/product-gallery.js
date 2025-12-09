// Product Gallery JavaScript
document.addEventListener('DOMContentLoaded', function() {
    const mainImage = document.querySelector('.gallery-main img');
    const thumbnails = document.querySelectorAll('.gallery-thumb img');
    const prevButton = document.querySelector('.gallery-nav.prev');
    const nextButton = document.querySelector('.gallery-nav.next');
    let currentIndex = 0;

    // Function to update main image
    function updateMainImage(index) {
        const newSrc = thumbnails[index].src;
        mainImage.src = newSrc;
        
        // Update active thumbnail
        document.querySelector('.gallery-thumb.active')?.classList.remove('active');
        thumbnails[index].parentElement.classList.add('active');
        
        currentIndex = index;
    }

    // Add click handlers to thumbnails
    thumbnails.forEach((thumb, index) => {
        thumb.addEventListener('click', () => updateMainImage(index));
    });

    // Navigation buttons
    if (prevButton && nextButton) {
        prevButton.addEventListener('click', () => {
            currentIndex = (currentIndex - 1 + thumbnails.length) % thumbnails.length;
            updateMainImage(currentIndex);
        });

        nextButton.addEventListener('click', () => {
            currentIndex = (currentIndex + 1) % thumbnails.length;
            updateMainImage(currentIndex);
        });
    }

    // Keyboard navigation
    document.addEventListener('keydown', (e) => {
        if (e.key === 'ArrowLeft') {
            currentIndex = (currentIndex - 1 + thumbnails.length) % thumbnails.length;
            updateMainImage(currentIndex);
        } else if (e.key === 'ArrowRight') {
            currentIndex = (currentIndex + 1) % thumbnails.length;
            updateMainImage(currentIndex);
        }
    });

    // Touch swipe support
    let touchStartX = 0;
    let touchEndX = 0;

    mainImage.parentElement.addEventListener('touchstart', (e) => {
        touchStartX = e.changedTouches[0].screenX;
    });

    mainImage.parentElement.addEventListener('touchend', (e) => {
        touchEndX = e.changedTouches[0].screenX;
        handleSwipe();
    });

    function handleSwipe() {
        const swipeThreshold = 50;
        const swipeLength = touchEndX - touchStartX;
        
        if (Math.abs(swipeLength) > swipeThreshold) {
            if (swipeLength > 0) {
                // Swipe right - show previous image
                currentIndex = (currentIndex - 1 + thumbnails.length) % thumbnails.length;
            } else {
                // Swipe left - show next image
                currentIndex = (currentIndex + 1) % thumbnails.length;
            }
            updateMainImage(currentIndex);
        }
    }

    // Initialize first image as active
    if (thumbnails.length > 0) {
        updateMainImage(0);
    }

    // Lazy loading for thumbnails
    if ('IntersectionObserver' in window) {
        const imageObserver = new IntersectionObserver((entries, observer) => {
            entries.forEach(entry => {
                if (entry.isIntersecting) {
                    const img = entry.target;
                    img.src = img.dataset.src;
                    img.removeAttribute('data-src');
                    observer.unobserve(img);
                }
            });
        });

        thumbnails.forEach(img => {
            if (img.dataset.src) {
                imageObserver.observe(img);
            }
        });
    }
});