




class ExternalComponentHandler {
    constructor(componentsBasePath = 'components/') {
        this.basePath = componentsBasePath;
        this.loadedSvgs = new Map();
    }

    


    async loadSvg(filename) {
        if (this.loadedSvgs.has(filename)) {
            return this.loadedSvgs.get(filename);
        }

        try {
            const response = await fetch(`${this.basePath}${filename}.svg`);
            if (!response.ok) throw new Error(`Failed to load ${filename}.svg`);
            
            const svgContent = await response.text();
            this.loadedSvgs.set(filename, svgContent);
            return svgContent;
        } catch (error) {
            console.error('Error loading SVG:', error);
            return null;
        }
    }

    


    createScalableComponent(svgContent, scale = 1.0, anchorX = 0, anchorY = 0) {
        const parser = new DOMParser();
        const svgDoc = parser.parseFromString(svgContent, 'image/svg+xml');
        const svgElement = svgDoc.documentElement;

         
        const viewBox = svgElement.getAttribute('viewBox');
        let width = parseFloat(svgElement.getAttribute('width')) || 100;
        let height = parseFloat(svgElement.getAttribute('height')) || 100;

        if (viewBox) {
            const parts = viewBox.split(/\s+/);
            if (parts.length >= 4) {
                width = parseFloat(parts[2]);
                height = parseFloat(parts[3]);
            }
        }

         
        const wrapper = document.createElementNS('http://www.w3.org/2000/svg', 'g');
        wrapper.setAttribute('class', 'scalable-component');
        wrapper.setAttribute('data-scale', scale);
        wrapper.setAttribute('data-anchor-x', anchorX);
        wrapper.setAttribute('data-anchor-y', anchorY);
        wrapper.setAttribute('data-original-width', width);
        wrapper.setAttribute('data-original-height', height);

         
        this.applyScale(wrapper, scale, anchorX, anchorY);

         
        const anchorPoint = document.createElementNS('http://www.w3.org/2000/svg', 'circle');
        anchorPoint.setAttribute('cx', anchorX);
        anchorPoint.setAttribute('cy', anchorY);
        anchorPoint.setAttribute('r', 5);
        anchorPoint.setAttribute('fill', '#000');
        anchorPoint.setAttribute('class', 'anchor-point');
        anchorPoint.style.pointerEvents = 'none';

         
        const contentGroup = document.createElementNS('http://www.w3.org/2000/svg', 'g');
        contentGroup.setAttribute('class', 'component-content');
        
         
        while (svgElement.firstChild) {
            contentGroup.appendChild(svgElement.firstChild);
        }

        wrapper.appendChild(contentGroup);
        wrapper.appendChild(anchorPoint);

        return wrapper;
    }

    


    applyScale(element, scale, anchorX = 0, anchorY = 0) {
         
         
        const transform = `translate(${anchorX}, ${anchorY}) scale(${scale}) translate(${-anchorX}, ${-anchorY})`;
        
        const contentGroup = element.querySelector('.component-content');
        if (contentGroup) {
            contentGroup.setAttribute('transform', transform);
        }
        
        element.setAttribute('data-scale', scale);
    }

    


    updateScale(componentElement, newScale) {
        const anchorX = parseFloat(componentElement.getAttribute('data-anchor-x')) || 0;
        const anchorY = parseFloat(componentElement.getAttribute('data-anchor-y')) || 0;
        this.applyScale(componentElement, newScale, anchorX, anchorY);
    }

    


    getThumbnailPath(filename) {
        return `${this.basePath}${filename}.png`;
    }
}

 
window.externalComponentHandler = new ExternalComponentHandler();




function initScaleSliders() {
    document.querySelectorAll('[data-param="scale_factor"]').forEach(slider => {
        slider.addEventListener('input', function(e) {
            const componentId = this.closest('.component-params')?.dataset.componentId;
            const newScale = parseFloat(this.value);
            
            if (componentId) {
                const componentElement = document.querySelector(`[data-instance-id="${componentId}"] .scalable-component`);
                if (componentElement) {
                    window.externalComponentHandler.updateScale(componentElement, newScale);
                }
            }
            
             
            const valueDisplay = this.parentElement.querySelector('.slider-value');
            if (valueDisplay) {
                valueDisplay.textContent = newScale.toFixed(1) + 'x';
            }
        });
    });
}

 
document.addEventListener('DOMContentLoaded', initScaleSliders);
