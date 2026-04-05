 
 

(function() {
  'use strict';

  console.log('[Grouping] Script loading...');

   
  const componentGroups = new Map();
   
  const instanceToGroup = new Map();
   
  let groupIdCounter = 1;
  
   
  const JOIN_TOLERANCE = 100;   

   
  function getCurrentGroups() {
    return window.currentGroups || (typeof currentGroups !== 'undefined' ? currentGroups : {});
  }

   
  function getComponentPosition(instanceId) {
    const groups = getCurrentGroups();
    const groupData = groups[instanceId];
    
    if (!groupData) {
      console.log(`[Grouping] Instance ${instanceId} not found in currentGroups`);
      return null;
    }
    
     
    let translateX = 0, translateY = 0;
    if (groupData.groupEl) {
      const transform = groupData.groupEl.getAttribute('transform') || '';
      const match = /translate\(([-\d.]+),\s*([-\d.]+)\)/.exec(transform);
      if (match) {
        translateX = parseFloat(match[1]) || 0;
        translateY = parseFloat(match[2]) || 0;
      }
      
       
      const anchor = groupData.groupEl.querySelector('.anchor-point');
      if (anchor) {
        const anchorX = parseFloat(anchor.getAttribute('cx')) || 0;
        const anchorY = parseFloat(anchor.getAttribute('cy')) || 0;
        return {
          x: translateX + anchorX,
          y: translateY + anchorY
        };
      }
    }
    
     
    if (groupData.meta && groupData.meta.at) {
      return { x: groupData.meta.at.x || 0, y: groupData.meta.at.y || 0 };
    }
    
    return { x: translateX, y: translateY };
  }

   
  function findNearbyComponents() {
    const pairs = [];
    const groups = getCurrentGroups();
    const instanceIds = Object.keys(groups);
    
    console.log(`[Grouping] Checking ${instanceIds.length} components:`, instanceIds);
    
    for (const id of instanceIds) {
      const pos = getComponentPosition(id);
      console.log(`[Grouping] Component ${id} at position:`, pos);
    }
    
    for (let i = 0; i < instanceIds.length; i++) {
      for (let j = i + 1; j < instanceIds.length; j++) {
        const pos1 = getComponentPosition(instanceIds[i]);
        const pos2 = getComponentPosition(instanceIds[j]);
        
        if (!pos1 || !pos2) {
          console.log(`[Grouping] Skipping pair ${instanceIds[i]} - ${instanceIds[j]}: missing position`);
          continue;
        }
        
        const distance = Math.sqrt(
          Math.pow(pos1.x - pos2.x, 2) + Math.pow(pos1.y - pos2.y, 2)
        );
        
        console.log(`[Grouping] Distance between ${instanceIds[i]} and ${instanceIds[j]}: ${distance.toFixed(2)} (tolerance: ${JOIN_TOLERANCE})`);
        
        if (distance <= JOIN_TOLERANCE) {
          pairs.push([instanceIds[i], instanceIds[j]]);
          console.log(`[Grouping] Found nearby pair: ${instanceIds[i]} - ${instanceIds[j]}`);
        }
      }
    }
    
    return pairs;
  }

   
  function joinComponents() {
    console.log('[Grouping] joinComponents called');
    console.log('[Grouping] currentGroups:', getCurrentGroups());
    
    const pairs = findNearbyComponents();
    let joinedCount = 0;
    
    console.log(`[Grouping] Found ${pairs.length} nearby pairs`);
    
    if (pairs.length === 0) {
      showNotification('Žádné komponenty k spojení (posuňte komponenty blízko sebe)', 'info');
      return 0;
    }
    
    for (const [id1, id2] of pairs) {
      const group1 = instanceToGroup.get(id1);
      const group2 = instanceToGroup.get(id2);
      
      if (group1 && group2 && group1 === group2) {
        continue;
      }
      
      let targetGroupId;
      
      if (!group1 && !group2) {
        targetGroupId = `group_${groupIdCounter++}`;
        componentGroups.set(targetGroupId, new Set([id1, id2]));
        instanceToGroup.set(id1, targetGroupId);
        instanceToGroup.set(id2, targetGroupId);
        joinedCount += 2;
      } else if (group1 && !group2) {
        componentGroups.get(group1).add(id2);
        instanceToGroup.set(id2, group1);
        joinedCount += 1;
      } else if (!group1 && group2) {
        componentGroups.get(group2).add(id1);
        instanceToGroup.set(id1, group2);
        joinedCount += 1;
      } else if (group1 !== group2) {
        const members2 = componentGroups.get(group2);
        for (const memberId of members2) {
          componentGroups.get(group1).add(memberId);
          instanceToGroup.set(memberId, group1);
        }
        componentGroups.delete(group2);
        joinedCount += members2.size;
      }
    }
    
     
    const groups = getCurrentGroups();
    for (const [instanceId, groupId] of instanceToGroup) {
      const groupData = groups[instanceId];
      if (groupData?.groupEl) {
        groupData.groupEl.classList.add('grouped');
        groupData.groupEl.setAttribute('data-group-id', groupId);
      }
    }
    
     
    setTimeout(() => {
      for (const [instanceId] of instanceToGroup) {
        const gd = getCurrentGroups()[instanceId];
        if (gd?.groupEl) {
          gd.groupEl.classList.remove('grouped');
        }
      }
    }, 2000);
    
    if (joinedCount > 0) {
      console.log(`[Grouping] Spojeno ${joinedCount} komponent do ${componentGroups.size} skupin`);
      showNotification(`Spojeno! (${componentGroups.size} skupin)`, 'success');
    }
    
    return joinedCount;
  }

   
  function unjoinAllComponents() {
    console.log('[Grouping] unjoinAllComponents called');
    const count = instanceToGroup.size;
    const groups = getCurrentGroups();
    
    for (const instanceId of instanceToGroup.keys()) {
      const groupData = groups[instanceId];
      if (groupData?.groupEl) {
        groupData.groupEl.classList.remove('grouped');
        groupData.groupEl.removeAttribute('data-group-id');
      }
    }
    
    componentGroups.clear();
    instanceToGroup.clear();
    
    if (count > 0) {
      showNotification(`Rozpojeno ${count} komponent`, 'success');
    }
    
    return count;
  }

   
  function getGroupMembers(instanceId) {
    const groupId = instanceToGroup.get(instanceId);
    if (!groupId) return [instanceId];
    return [...(componentGroups.get(groupId) || [])];
  }

   
  function deleteGroupMembers(instanceId) {
    const members = getGroupMembers(instanceId);
    const groups = getCurrentGroups();
    const deletedIds = [];
    
     
    const groupId = instanceToGroup.get(instanceId);
    
    for (const memberId of members) {
      const groupData = groups[memberId];
      if (groupData) {
        const g = groupData.groupEl;
        if (g && g.parentNode) {
          g.parentNode.removeChild(g);
        }
        delete groups[memberId];
        deletedIds.push(memberId);
      }
      instanceToGroup.delete(memberId);
    }
    
    if (groupId) {
      componentGroups.delete(groupId);
    }
    
    window.currentGroups = groups;
    
    console.log(`[Grouping] Deleted ${deletedIds.length} components:`, deletedIds);
    return deletedIds;
  }

   
  function moveGroup(instanceId, deltaX, deltaY) {
    const members = getGroupMembers(instanceId);
    const groups = getCurrentGroups();
    
    for (const memberId of members) {
      if (memberId === instanceId) continue;
      
      const groupData = groups[memberId];
      if (!groupData) continue;
      
      const at = groupData.meta?.at || { x: 0, y: 0, rotation: 0 };
      const newX = at.x + deltaX;
      const newY = at.y + deltaY;
      
      groupData.meta.at = { ...at, x: newX, y: newY };
      
      const g = groupData.groupEl;
      if (g) {
        const rot = at.rotation || 0;
        const catalog = window.catalog || {};
        const comp = catalog.components?.find(c => c.id === groupData.meta.ref);
        const params = (typeof window.getInstanceParams === 'function') 
          ? window.getInstanceParams(memberId, comp) 
          : {};
        let centerX = 0, centerY = 0;
        if (comp?.component_svg_template && comp?.type === 'modular') {
          centerX = (params.width || 200) / 2;
          centerY = (params.height || 250) / 2;
        }
        g.setAttribute('transform', `translate(${newX},${newY}) rotate(${rot} ${centerX} ${centerY})`);
      }
    }
  }

   
  function showNotification(message, type = 'info') {
    console.log(`[Grouping] Notification: ${message} (${type})`);
    
    const old = document.querySelector('.grouping-notification');
    if (old) old.remove();
    
    const notification = document.createElement('div');
    notification.className = 'grouping-notification';
    notification.textContent = message;
    notification.style.cssText = `
      position: fixed;
      bottom: 20px;
      left: 50%;
      transform: translateX(-50%);
      padding: 12px 24px;
      border-radius: 8px;
      font-size: 14px;
      font-weight: 600;
      z-index: 10000;
      animation: groupSlideUp 0.3s ease;
      ${type === 'success' ? 'background: #10b981; color: white;' : ''}
      ${type === 'info' ? 'background: #3b82f6; color: white;' : ''}
      ${type === 'error' ? 'background: #ef4444; color: white;' : ''}
    `;
    
    document.body.appendChild(notification);
    
    setTimeout(() => {
      notification.style.opacity = '0';
      notification.style.transition = 'opacity 0.3s';
      setTimeout(() => notification.remove(), 300);
    }, 2500);
  }

   
  const style = document.createElement('style');
  style.textContent = `
    @keyframes groupSlideUp {
      from { opacity: 0; transform: translateX(-50%) translateY(20px); }
      to { opacity: 1; transform: translateX(-50%) translateY(0); }
    }
    g.grouped {
      filter: drop-shadow(0 0 4px #3b82f6);
    }
    g.grouped .anchor-point {
      fill: #3b82f6 !important;
      stroke: #1d4ed8 !important;
    }
  `;
  document.head.appendChild(style);

   
  window.groupingModule = {
    joinComponents,
    unjoinAllComponents,
    getGroupMembers,
    moveGroup,
    deleteGroupMembers,
    isInGroup: (id) => instanceToGroup.has(id),
    getGroupId: (id) => instanceToGroup.get(id),
    debug: () => {
      console.log('=== Grouping Debug ===');
      console.log('currentGroups:', getCurrentGroups());
      console.log('componentGroups:', [...componentGroups.entries()]);
      console.log('instanceToGroup:', [...instanceToGroup.entries()]);
    }
  };

   
  function initGroupingButtons() {
    console.log('[Grouping] Initializing buttons...');
    
    const joinBtn = document.getElementById('btnJoin');
    const joinBtnText = document.getElementById('btnJoinText');
    
    console.log('[Grouping] btnJoin found:', !!joinBtn);
    
    if (joinBtn) {
       
      const newJoinBtn = joinBtn.cloneNode(true);
      joinBtn.parentNode.replaceChild(newJoinBtn, joinBtn);
      
       
      const newJoinBtnText = newJoinBtn.querySelector('#btnJoinText');
      
      newJoinBtn.addEventListener('click', function(e) {
        e.preventDefault();
        e.stopPropagation();
        console.log('[Grouping] Join/Unjoin toggle button clicked!');
        
        const currentState = newJoinBtn.dataset.state || 'disconnected';
        
        if (currentState === 'disconnected') {
           
          const joinedCount = joinComponents();
          if (joinedCount > 0) {
            newJoinBtn.dataset.state = 'connected';
            if (newJoinBtnText) {
              newJoinBtnText.textContent = 'Rozpojit';
            }
            newJoinBtn.title = 'Rozpojit všechny komponenty';
          }
        } else {
           
          unjoinAllComponents();
          newJoinBtn.dataset.state = 'disconnected';
          if (newJoinBtnText) {
            newJoinBtnText.textContent = 'Spojit';
          }
          newJoinBtn.title = 'Spojit komponenty na stejné pozici';
        }
      });
      console.log('[Grouping] Join/Unjoin toggle button listener attached');
    }
  }

   
  function init() {
    console.log('[Grouping] Init called, readyState:', document.readyState);
    initGroupingButtons();
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', init);
  } else {
     
    init();
  }
  
   
  window.addEventListener('load', function() {
    console.log('[Grouping] Window load event');
    setTimeout(initGroupingButtons, 100);
  });

  console.log('[Grouping] Script loaded, module:', window.groupingModule);

})();
