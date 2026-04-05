



const COMPONENT_CATEGORIES = {
    nadoby: {
        name: 'Nádoby',
        icon: '🧪',
        types: ['flask', 'beaker', 'bath', 'tube'],
        order: 1
    },
    pristroje: {
        name: 'Přístroje',
        icon: '⚗️',
        types: ['condenser'],
        order: 2
    },
    mereni: {
        name: 'Měření',
        icon: '📏',
        types: ['cylinder', 'instrument'],
        order: 3
    },
    montaz: {
        name: 'Montáž',
        icon: '🔧',
        types: ['stopper', 'stand', 'clamp', 'holder'],
        order: 4
    },
    spoje: {
        name: 'Spoje',
        icon: '🔌',
        types: ['tubing', 'connector'],
        order: 5
    },
    nastroje: {
        name: 'Nástroje',
        icon: '🛠️',
        types: ['tool'],
        order: 6
    },
    ostatni: {
        name: 'Ostatní',
        icon: '📁',
        types: ['demo', 'modular'],
        order: 7
    }
};




async function renderComponent(componentData, container, instanceId) {
    const { type, component_source, component_file, component_svg } = componentData;
    
     
    if (component_source === 'external' && component_file) {
        const svgContent = await window.externalComponentHandler.loadSvg(component_file);
        if (svgContent) {
            const scale = componentData.params?.scale_factor?.default || 1.0;
            const scalableComponent = window.externalComponentHandler.createScalableComponent(
                svgContent, 
                scale,
                0, 0   
            );
            scalableComponent.setAttribute('data-instance-id', instanceId);
            container.appendChild(scalableComponent);
            return scalableComponent;
        }
    }
    
     
    if (component_svg) {
        container.innerHTML = component_svg;
        return container.firstElementChild;
    }
    
    return null;
}




function createThumbnail(componentData) {
    const { component_source, thumbnail_file, component_svg, component_file } = componentData;
    
     
    if (component_source === 'external' && thumbnail_file) {
        const img = document.createElement('img');
        img.src = `components/${thumbnail_file}`;
        img.alt = componentData.name;
        img.className = 'component-thumbnail';
        img.style.maxWidth = '40px';
        img.style.maxHeight = '40px';
        img.style.objectFit = 'contain';
        return img;
    }
    
     
    if (component_svg) {
        const container = document.createElement('div');
        container.className = 'component-thumbnail-svg';
        container.innerHTML = component_svg;
        container.style.transform = 'scale(0.3)';
        container.style.transformOrigin = 'center';
        return container;
    }
    
     
    const placeholder = document.createElement('div');
    placeholder.className = 'component-thumbnail-placeholder';
    placeholder.textContent = '?';
    return placeholder;
}
