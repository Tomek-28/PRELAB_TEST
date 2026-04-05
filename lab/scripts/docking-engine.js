










(function(global) {
  'use strict';

   
   
   
  
  const CONFIG = {
    SNAP_DISTANCE: 18,             
    HIGHLIGHT_DISTANCE: 35,        
    CONNECTOR_RADIUS: 8,           
    CONNECTOR_COLOR: '#3b82f6',    
    CONNECTOR_PARTIAL: '#a855f7',  
    CONNECTOR_HOVER: '#22c55e',    
    CONNECTOR_CONNECTED: '#a855f7',  
    CONNECTOR_STROKE: '#ffffff',   
    ANIMATION_DURATION: 120        
  };

   
   
   
  
   
   
  const components = new Map();
  
   
   
  const connections = new Map();

   
  let dragState = {
    active: false,
    instanceId: null,
    startPos: null,
    nearbyConnectors: []  
  };

   
   
   
  
  




  function registerComponent(instanceId, componentDef) {
    const connectors = [];
    
     
    const scale = componentDef.scale !== undefined ? componentDef.scale : 1.0;
    
     
    const zIndex = componentDef.z_index !== undefined ? componentDef.z_index : 100;
    
    console.log(`[DockingEngine] Registering ${instanceId}: z_index=${zIndex}, scale=${scale}`);
    
     
    if (componentDef.connectors && Array.isArray(componentDef.connectors)) {
      componentDef.connectors.forEach((conn, index) => {
         
         
        const capacity = conn.number !== undefined ? conn.number : 1;
        
        console.log(`[DockingEngine]   Connector ${conn.id}: number=${conn.number}, capacity=${capacity}`);
        
        connectors.push({
          id: conn.id || String.fromCharCode(65 + index),  
          x: (conn.x || 0) * scale,
          y: (conn.y || 0) * scale,
          capacity: capacity,            
          connections: [],               
           
          connected: null,
          connectedPort: null
        });
      });
    }
    
     
    if (connectors.length === 0) {
      connectors.push({
        id: 'A',
        x: 0,
        y: 0,
        capacity: 1,
        connections: [],
        connected: null,
        connectedPort: null
      });
    }
    
    components.set(instanceId, {
      componentId: componentDef.id,
      name: componentDef.name || componentDef.id,
      scale: scale,
      zIndex: zIndex,
      connectors: connectors
    });
    
    console.log(`[DockingEngine] Registered: ${instanceId} (scale: ${scale}, z-index: ${zIndex}) with ${connectors.length} connectors`);
    
     
    setTimeout(() => updateConnectorVisuals(), 50);
  }

  


  function unregisterComponent(instanceId) {
     
    const toRemove = [];
    connections.forEach((conn, key) => {
      if (conn.from.instance === instanceId || conn.to.instance === instanceId) {
        toRemove.push(key);
      }
    });
    
    toRemove.forEach(key => {
      const conn = connections.get(key);
       
      if (conn.from.instance === instanceId) {
        clearConnectorState(conn.to.instance, conn.to.port);
      } else {
        clearConnectorState(conn.from.instance, conn.from.port);
      }
      connections.delete(key);
    });
    
    components.delete(instanceId);
    console.log(`[DockingEngine] Unregistered: ${instanceId}`);
  }

  function clearConnectorState(instanceId, portId, targetInstanceId = null, targetPortId = null) {
    const comp = components.get(instanceId);
    if (comp) {
      const connector = comp.connectors.find(c => c.id === portId);
      if (connector) {
        if (targetInstanceId && targetPortId) {
           
          connector.connections = connector.connections.filter(
            c => !(c.instance === targetInstanceId && c.port === targetPortId)
          );
        } else {
           
          connector.connections = [];
        }
         
        if (connector.connections.length === 0) {
          connector.connected = null;
          connector.connectedPort = null;
        } else {
           
          connector.connected = connector.connections[0].instance;
          connector.connectedPort = connector.connections[0].port;
        }
      }
    }
  }
  
  


  function hasCapacity(instanceId, portId) {
    const comp = components.get(instanceId);
    if (!comp) return false;
    
    const connector = comp.connectors.find(c => c.id === portId);
    return !!connector;
  }
  
  


  function isFullyConnected(instanceId, portId) {
    const comp = components.get(instanceId);
    if (!comp) return false;
    
    const connector = comp.connectors.find(c => c.id === portId);
    if (!connector) return false;
    
    return false;
  }
  
  


  function getConnectorState(instanceId, portId) {
    const comp = components.get(instanceId);
    if (!comp) return 'free';
    
    const connector = comp.connectors.find(c => c.id === portId);
    if (!connector) return 'free';
    
    return connector.connections.length > 0 ? 'connected' : 'free';
  }

   
   
   
  
  


  function getAnchorOffset(instanceId) {
    const comp = components.get(instanceId);
    if (!comp || comp.connectors.length === 0) return { x: 0, y: 0 };
    
     
    const anchorConn = comp.connectors[0];
    return { x: anchorConn.x, y: anchorConn.y };
  }

  




  function getRotationCenter(instanceId) {
     
    if (window.instanceRotationCenters?.has(instanceId)) {
      return window.instanceRotationCenters.get(instanceId);
    }
     
    const groupData = window.currentGroups?.[instanceId];
    if (groupData?.groupEl) {
      const transform = groupData.groupEl.getAttribute('transform') || '';
      const rotateMatch = /rotate\([-\d.]+,\s*([-\d.]+),\s*([-\d.]+)\)/.exec(transform);
      if (rotateMatch) {
        return { cx: parseFloat(rotateMatch[1]), cy: parseFloat(rotateMatch[2]) };
      }
       
      const flipMatch = /translate\(([-\d.]+),([-\d.]+)\)\s*scale\(/.exec(transform);
      if (flipMatch) {
        return { cx: parseFloat(flipMatch[1]), cy: parseFloat(flipMatch[2]) };
      }
    }
     
    return { cx: 0, cy: 0 };
  }

  


  function rotatePointAroundCenter(px, py, cx, cy, cos, sin) {
    const dx = px - cx;
    const dy = py - cy;
    return {
      x: cx + dx * cos - dy * sin,
      y: cy + dx * sin + dy * cos
    };
  }

  



  function getConnectorPosition(instanceId, portId) {
    const comp = components.get(instanceId);
    if (!comp) return null;
    
    const connector = comp.connectors.find(c => c.id === portId);
    if (!connector) return null;
    
    const groupData = window.currentGroups?.[instanceId];
    if (!groupData?.meta?.at) return null;
    
    const pos = groupData.meta.at;
    
     
    const rotation = pos.rotation || window.instanceRotations?.get(instanceId) || 0;
    const flip = window.instanceFlips?.get(instanceId) || { flipH: false, flipV: false };
    const hasFlip = flip.flipH || flip.flipV;
    
     
    if (rotation === 0 && !hasFlip) {
      return {
        x: pos.x + connector.x,
        y: pos.y + connector.y
      };
    }
    
     
    const center = getRotationCenter(instanceId);
    
     
    let localX = connector.x;
    let localY = connector.y;
    if (hasFlip) {
      const sx = flip.flipH ? -1 : 1;
      const sy = flip.flipV ? -1 : 1;
      localX = center.cx + sx * (localX - center.cx);
      localY = center.cy + sy * (localY - center.cy);
    }
    
     
    if (rotation !== 0) {
      const radians = rotation * Math.PI / 180;
      const cos = Math.cos(radians);
      const sin = Math.sin(radians);
      const rotated = rotatePointAroundCenter(localX, localY, center.cx, center.cy, cos, sin);
      localX = rotated.x;
      localY = rotated.y;
    }
    
    return {
      x: pos.x + localX,
      y: pos.y + localY
    };
  }

  


  function getAllConnectorPositions(instanceId) {
    const comp = components.get(instanceId);
    if (!comp) return [];
    
    return comp.connectors.map(conn => ({
      ...conn,
      position: getConnectorPosition(instanceId, conn.id)
    })).filter(c => c.position !== null);
  }

   
   
   
  
  function generateConnectionKey(inst1, port1, inst2, port2) {
    const a = `${inst1}:${port1}`;
    const b = `${inst2}:${port2}`;
    return a < b ? `${a}--${b}` : `${b}--${a}`;
  }

  



  function createConnection(instanceA, portA, instanceB, portB) {
    const compA = components.get(instanceA);
    const compB = components.get(instanceB);
    
    if (!compA || !compB) return false;
    
    const connA = compA.connectors.find(c => c.id === portA);
    const connB = compB.connectors.find(c => c.id === portB);
    
    if (!connA || !connB) return false;
    
    const key = generateConnectionKey(instanceA, portA, instanceB, portB);
    
     
    if (connections.has(key)) {
      console.log('[DockingEngine] Connection already exists');
      return false;
    }
    
    connections.set(key, {
      from: { instance: instanceA, port: portA },
      to: { instance: instanceB, port: portB }
    });
    
     
    connA.connections.push({ instance: instanceB, port: portB });
    connB.connections.push({ instance: instanceA, port: portA });
    
     
    connA.connected = instanceB;
    connA.connectedPort = portB;
    connB.connected = instanceA;
    connB.connectedPort = portA;
    
    console.log(`[DockingEngine] Connected: ${instanceA}:${portA} <-> ${instanceB}:${portB} (A: ${connA.connections.length}, B: ${connB.connections.length})`);
    
     
    reorderByZIndex();
    
     
    reorderConnectorCircles(instanceA, portA, instanceB, portB);
    
     
    updateConnectorVisuals();
    updateSidePanel();
    
     
    if (typeof window.onConnectionChange === 'function') {
      window.onConnectionChange();
    }
    
    return true;
  }

  


  function disconnect(instanceA, portA, instanceB, portB) {
    const key = generateConnectionKey(instanceA, portA, instanceB, portB);
    
    if (!connections.has(key)) return false;
    
    connections.delete(key);
    
     
    clearConnectorState(instanceA, portA, instanceB, portB);
    clearConnectorState(instanceB, portB, instanceA, portA);
    
    console.log(`[DockingEngine] Disconnected: ${instanceA}:${portA} <-> ${instanceB}:${portB}`);
    
     
    const compA = components.get(instanceA);
    const compB = components.get(instanceB);
    const connA = compA?.connectors.find(c => c.id === portA);
    const connB = compB?.connectors.find(c => c.id === portB);
    
     
    if (!connA || connA.connections.length === 0) {
      removeMergedConnector(instanceA, portA);
      showOriginalConnector(instanceA, portA);
    }
    
     
    if (!connB || connB.connections.length === 0) {
      removeMergedConnector(instanceB, portB);
      showOriginalConnector(instanceB, portB);
    }
    
     
     
    
    updateConnectorVisuals();
    updateSidePanel();
    
     
    if (typeof window.onConnectionChange === 'function') {
      window.onConnectionChange();
    }
    
    return true;
  }

  






  function disconnectPort(instanceId, portId, targetInstanceId = null, targetPortId = null) {
    const comp = components.get(instanceId);
    if (!comp) return false;
    
    const connector = comp.connectors.find(c => c.id === portId);
    if (!connector || connector.connections.length === 0) return false;
    
     
    if (targetInstanceId && targetPortId) {
      return disconnect(instanceId, portId, targetInstanceId, targetPortId);
    }
    
     
    const firstConn = connector.connections[0];
    if (!firstConn) return false;
    
    return disconnect(instanceId, portId, firstConn.instance, firstConn.port);
  }

  


  function disconnectAll() {
    const connectionCount = connections.size;
    if (connectionCount === 0) {
      console.log('[DockingEngine] No connections to disconnect');
      return 0;
    }
    
     
    const keys = Array.from(connections.keys());
    keys.forEach(key => {
      const conn = connections.get(key);
      if (conn) {
         
        clearConnectorState(conn.from.instance, conn.from.port, conn.to.instance, conn.to.port);
        clearConnectorState(conn.to.instance, conn.to.port, conn.from.instance, conn.from.port);
      }
    });
    
     
    connections.clear();
    
    console.log(`[DockingEngine] Disconnected all ${connectionCount} connections`);
    
    updateConnectorVisuals();
    updateSidePanel();
    
    return connectionCount;
  }

   
   
   
  
  function distance(p1, p2) {
    return Math.sqrt(Math.pow(p2.x - p1.x, 2) + Math.pow(p2.y - p1.y, 2));
  }

  



  function findNearbyConnectors(draggedInstanceId, currentPosition) {
    const nearby = [];
    const draggedComp = components.get(draggedInstanceId);
    const connectedTree = getConnectedTree(draggedInstanceId);
    
    if (!draggedComp) return nearby;
    
     
    const groupData = window.currentGroups?.[draggedInstanceId];
    const rotation = groupData?.meta?.at?.rotation || window.instanceRotations?.get(draggedInstanceId) || 0;
    const flip = window.instanceFlips?.get(draggedInstanceId) || { flipH: false, flipV: false };
    const hasFlip = flip.flipH || flip.flipV;
    const radians = rotation * Math.PI / 180;
    const cos = Math.cos(radians);
    const sin = Math.sin(radians);
    
     
    const center = getRotationCenter(draggedInstanceId);
    
     
    draggedComp.connectors.forEach(myConn => {
       
      let connX = myConn.x;
      let connY = myConn.y;
      
       
      if (hasFlip) {
        const sx = flip.flipH ? -1 : 1;
        const sy = flip.flipV ? -1 : 1;
        connX = center.cx + sx * (connX - center.cx);
        connY = center.cy + sy * (connY - center.cy);
      }
      
       
      if (rotation !== 0) {
        const rotated = rotatePointAroundCenter(connX, connY, center.cx, center.cy, cos, sin);
        connX = rotated.x;
        connY = rotated.y;
      }
      
      const myPos = {
        x: currentPosition.x + connX,
        y: currentPosition.y + connY
      };
      
       
      components.forEach((targetComp, targetInstanceId) => {
        if (targetInstanceId === draggedInstanceId) return;
        if (connectedTree.has(targetInstanceId)) return;
        
        targetComp.connectors.forEach(targetConn => {
          const targetPos = getConnectorPosition(targetInstanceId, targetConn.id);
          if (!targetPos) return;
          
          const dist = distance(myPos, targetPos);
          
          if (dist <= CONFIG.HIGHLIGHT_DISTANCE) {
            nearby.push({
              myPort: myConn.id,
              myPosition: myPos,
              targetInstance: targetInstanceId,
              targetPort: targetConn.id,
              targetPosition: targetPos,
              distance: dist
            });
          }
        });
      });
    });
    
     
    nearby.sort((a, b) => a.distance - b.distance);
    
    return nearby;
  }

   
   
   
  
  



  function calculateSnapPosition(draggedInstanceId, nearbyMatch) {
    const draggedComp = components.get(draggedInstanceId);
    if (!draggedComp) return null;
    
    const myConn = draggedComp.connectors.find(c => c.id === nearbyMatch.myPort);
    if (!myConn) return null;
    
    const groupData = window.currentGroups?.[draggedInstanceId];
    const rotation = groupData?.meta?.at?.rotation || window.instanceRotations?.get(draggedInstanceId) || 0;
    const flip = window.instanceFlips?.get(draggedInstanceId) || { flipH: false, flipV: false };
    const hasFlip = flip.flipH || flip.flipV;
    
     
    if (rotation === 0 && !hasFlip) {
      return {
        x: nearbyMatch.targetPosition.x - myConn.x,
        y: nearbyMatch.targetPosition.y - myConn.y
      };
    }
    
     
    const center = getRotationCenter(draggedInstanceId);
    
     
    let localX = myConn.x;
    let localY = myConn.y;
    if (hasFlip) {
      const sx = flip.flipH ? -1 : 1;
      const sy = flip.flipV ? -1 : 1;
      localX = center.cx + sx * (localX - center.cx);
      localY = center.cy + sy * (localY - center.cy);
    }
    
     
    if (rotation !== 0) {
      const radians = rotation * Math.PI / 180;
      const cos = Math.cos(radians);
      const sin = Math.sin(radians);
      const rotated = rotatePointAroundCenter(localX, localY, center.cx, center.cy, cos, sin);
      localX = rotated.x;
      localY = rotated.y;
    }
    
     
    return {
      x: nearbyMatch.targetPosition.x - localX,
      y: nearbyMatch.targetPosition.y - localY
    };
  }

  


  function executeSnap(draggedInstanceId, nearbyMatch) {
    const snapPos = calculateSnapPosition(draggedInstanceId, nearbyMatch);
    if (!snapPos) return false;
    
    const groupData = window.currentGroups?.[draggedInstanceId];
    if (!groupData) return false;
    
     
    const currentX = groupData.meta.at?.x || 0;
    const currentY = groupData.meta.at?.y || 0;
    const deltaX = snapPos.x - currentX;
    const deltaY = snapPos.y - currentY;
    
     
    const connectedTree = getConnectedTree(draggedInstanceId);
    
     
    groupData.meta.at = { x: snapPos.x, y: snapPos.y };
    
     
    const element = groupData.groupEl;
    if (element) {
       
      const rotateMatch = /rotate\(([-\d.]+)/.exec(element.getAttribute('transform') || '');
      const rotation = rotateMatch ? parseFloat(rotateMatch[1]) : (groupData.meta.at?.rotation || 0);
      
      element.style.transition = `transform ${CONFIG.ANIMATION_DURATION}ms ease-out`;
      let newTransform = `translate(${snapPos.x},${snapPos.y})`;
      if (rotation !== 0) {
         
        const fullRotateMatch = /rotate\(([-\d.]+)(?:,\s*([-\d.]+),\s*([-\d.]+))?\)/.exec(element.getAttribute('transform') || '');
        if (fullRotateMatch && fullRotateMatch[2] && fullRotateMatch[3]) {
          newTransform += ` rotate(${rotation}, ${fullRotateMatch[2]}, ${fullRotateMatch[3]})`;
        } else {
          const center = getRotationCenter(draggedInstanceId);
          if (center.cx !== 0 || center.cy !== 0) {
            newTransform += ` rotate(${rotation}, ${center.cx}, ${center.cy})`;
          } else {
            newTransform += ` rotate(${rotation})`;
          }
        }
      }
       
      const dragFlip = window.instanceFlips?.get(draggedInstanceId);
      if (dragFlip && (dragFlip.flipH || dragFlip.flipV)) {
        const center = getRotationCenter(draggedInstanceId);
        const sx = dragFlip.flipH ? -1 : 1;
        const sy = dragFlip.flipV ? -1 : 1;
        newTransform += ` translate(${center.cx},${center.cy}) scale(${sx},${sy}) translate(${-center.cx},${-center.cy})`;
      }
      element.setAttribute('transform', newTransform);
      
      setTimeout(() => {
        element.style.transition = '';
      }, CONFIG.ANIMATION_DURATION);
    }
    
     
    connectedTree.forEach(instanceId => {
      if (instanceId === draggedInstanceId) return;  
      
      const connGroupData = window.currentGroups?.[instanceId];
      if (!connGroupData) return;
      
      const connElement = connGroupData.groupEl;
      if (!connElement) return;
      
       
      const currentTransform = connElement.getAttribute('transform') || '';
      const translateMatch = /translate\(([-\d.]+),\s*([-\d.]+)\)/.exec(currentTransform);
      const rotMatch = /rotate\(([-\d.]+)/.exec(currentTransform);
      
      const cx = translateMatch ? parseFloat(translateMatch[1]) : (connGroupData.meta.at?.x || 0);
      const cy = translateMatch ? parseFloat(translateMatch[2]) : (connGroupData.meta.at?.y || 0);
      const rot = rotMatch ? parseFloat(rotMatch[1]) : (connGroupData.meta.at?.rotation || 0);
      
      const newX = cx + deltaX;
      const newY = cy + deltaY;
      
       
      connGroupData.meta.at = { x: newX, y: newY, rotation: rot };
      
       
      connElement.style.transition = `transform ${CONFIG.ANIMATION_DURATION}ms ease-out`;
      let connTransform = `translate(${newX},${newY})`;
      if (rot !== 0) {
         
        const fullRotMatch = /rotate\(([-\d.]+)(?:,\s*([-\d.]+),\s*([-\d.]+))?\)/.exec(currentTransform);
        if (fullRotMatch && fullRotMatch[2] && fullRotMatch[3]) {
          connTransform += ` rotate(${rot}, ${fullRotMatch[2]}, ${fullRotMatch[3]})`;
        } else {
          const connCenter = getRotationCenter(instanceId);
          if (connCenter.cx !== 0 || connCenter.cy !== 0) {
            connTransform += ` rotate(${rot}, ${connCenter.cx}, ${connCenter.cy})`;
          } else {
            connTransform += ` rotate(${rot})`;
          }
        }
      }
       
      const connFlip = window.instanceFlips?.get(instanceId);
      if (connFlip && (connFlip.flipH || connFlip.flipV)) {
        const connCenter = getRotationCenter(instanceId);
        const sx = connFlip.flipH ? -1 : 1;
        const sy = connFlip.flipV ? -1 : 1;
        connTransform += ` translate(${connCenter.cx},${connCenter.cy}) scale(${sx},${sy}) translate(${-connCenter.cx},${-connCenter.cy})`;
      }
      connElement.setAttribute('transform', connTransform);
      
      setTimeout(() => {
        connElement.style.transition = '';
      }, CONFIG.ANIMATION_DURATION);
    });
    
     
    const connectionCreated = createConnection(
      draggedInstanceId,
      nearbyMatch.myPort,
      nearbyMatch.targetInstance,
      nearbyMatch.targetPort
    );
    
    if (connectionCreated) {
      playSnapSound();
    }
    
    return connectionCreated;
  }

   
   
   
  
  



  function getConnectedTree(instanceId) {
    const visited = new Set();
    const queue = [instanceId];
    
    while (queue.length > 0) {
      const current = queue.shift();
      if (visited.has(current)) continue;
      visited.add(current);
      
      const comp = components.get(current);
      if (!comp) continue;
      
       
      comp.connectors.forEach(conn => {
         
        if (conn.connections && conn.connections.length > 0) {
          conn.connections.forEach(connection => {
            if (connection.instance && !visited.has(connection.instance)) {
              queue.push(connection.instance);
            }
          });
        }
         
        else if (conn.connected && !visited.has(conn.connected)) {
          queue.push(conn.connected);
        }
      });
    }
    
    return visited;
  }

  


  function moveConnectedTree(rootInstanceId, deltaX, deltaY) {
    const tree = getConnectedTree(rootInstanceId);
    
    tree.forEach(instanceId => {
      if (instanceId === rootInstanceId) return;  
      
      const groupData = window.currentGroups?.[instanceId];
      if (!groupData) return;
      
      const element = groupData.groupEl;
      if (!element) return;
      
       
      const currentTransform = element.getAttribute('transform') || '';
      const translateMatch = /translate\(([-\d.]+),\s*([-\d.]+)\)/.exec(currentTransform);
      const rotateMatch = /rotate\(([-\d.]+)/.exec(currentTransform);
      
      const currentX = translateMatch ? parseFloat(translateMatch[1]) : (groupData.meta.at?.x || 0);
      const currentY = translateMatch ? parseFloat(translateMatch[2]) : (groupData.meta.at?.y || 0);
      const rotation = rotateMatch ? parseFloat(rotateMatch[1]) : (groupData.meta.at?.rotation || 0);
      
      const newX = currentX + deltaX;
      const newY = currentY + deltaY;
      
       
      groupData.meta.at = { x: newX, y: newY, rotation: rotation };
      
       
      let newTransform = `translate(${newX},${newY})`;
      if (rotation !== 0) {
        const fullRotMatch = /rotate\(([-\d.]+)(?:,\s*([-\d.]+),\s*([-\d.]+))?\)/.exec(currentTransform);
        if (fullRotMatch && fullRotMatch[2] && fullRotMatch[3]) {
          newTransform += ` rotate(${rotation}, ${fullRotMatch[2]}, ${fullRotMatch[3]})`;
        } else {
          const treeCenter = getRotationCenter(instanceId);
          if (treeCenter.cx !== 0 || treeCenter.cy !== 0) {
            newTransform += ` rotate(${rotation}, ${treeCenter.cx}, ${treeCenter.cy})`;
          } else {
            newTransform += ` rotate(${rotation})`;
          }
        }
      }
       
      const treeFlip = window.instanceFlips?.get(instanceId);
      if (treeFlip && (treeFlip.flipH || treeFlip.flipV)) {
        const treeCenter = getRotationCenter(instanceId);
        const sx = treeFlip.flipH ? -1 : 1;
        const sy = treeFlip.flipV ? -1 : 1;
        newTransform += ` translate(${treeCenter.cx},${treeCenter.cy}) scale(${sx},${sy}) translate(${-treeCenter.cx},${-treeCenter.cy})`;
      }
      element.setAttribute('transform', newTransform);
    });
    
     
    updateOverlayPositions();
  }

   
   
   
  
  



  function reorderByZIndex() {
    const svg = document.getElementById('apparatusSvg');
    if (!svg) return;
    
     
    const groups = Array.from(svg.querySelectorAll('g[data-ref]'));
    
     
    groups.sort((a, b) => {
      const refA = a.getAttribute('data-ref');
      const refB = b.getAttribute('data-ref');
      const compA = components.get(refA);
      const compB = components.get(refB);
      const zIndexA = compA?.zIndex || 100;
      const zIndexB = compB?.zIndex || 100;
      return zIndexA - zIndexB;
    });
    
     
    groups.forEach(group => {
      svg.appendChild(group);  
    });
    
    console.log('[DockingEngine] Components reordered by z-index');
  }
  
  




  function createMergedConnector(instanceA, portA, instanceB, portB) {
    removeMergedConnector(instanceA, portA);
    removeMergedConnector(instanceB, portB);
    showOriginalConnector(instanceA, portA);
    showOriginalConnector(instanceB, portB);
  }
  
  


  function hideOriginalConnector(instanceId, portId) {
    const group = document.querySelector(`g[data-ref="${instanceId}"]`);
    if (!group) {
      console.log(`[DockingEngine] hideOriginalConnector: group not found for ${instanceId}`);
      return;
    }
    
    const circle = group.querySelector(`.conn[data-conn-id="${portId}"]`);
    if (circle) {
      circle.classList.add('merged-hidden');
      console.log(`[DockingEngine] Hidden connector ${instanceId}:${portId}`);
    } else {
      console.log(`[DockingEngine] hideOriginalConnector: circle not found for ${portId}`);
    }
    
    const connGroup = circle?.closest('.connector-group');
    if (connGroup) {
      connGroup.classList.add('merged-hidden');
    }
  }
  
  


  function showOriginalConnector(instanceId, portId) {
    const group = document.querySelector(`g[data-ref="${instanceId}"]`);
    if (!group) return;
    
    const circle = group.querySelector(`.conn[data-conn-id="${portId}"]`);
    if (circle) {
      circle.classList.remove('merged-hidden');
    }
    
    const connGroup = circle?.closest('.connector-group');
    if (connGroup) {
      connGroup.classList.remove('merged-hidden');
    }
  }
  
  


  function removeMergedConnector(instanceId, portId) {
    const svg = document.getElementById('apparatusSvg');
    if (!svg) return;
    
    const overlayGroup = svg.querySelector('#connector-overlay');
    if (!overlayGroup) return;
    
    const mergeKey = `${instanceId}:${portId}`;
    const merged = overlayGroup.querySelector(`[data-merge-key="${mergeKey}"]`);
    if (merged) {
      merged.remove();
      console.log(`[DockingEngine] Removed merged connector ${mergeKey}`);
    }
    
     
    showOriginalConnector(instanceId, portId);
  }
  
  


  function updateMergedConnectorPositions() {
    const svg = document.getElementById('apparatusSvg');
    if (!svg) return;
    
    const overlayGroup = svg.querySelector('#connector-overlay');
    if (!overlayGroup) return;
    
    overlayGroup.querySelectorAll('[data-merge-key]').forEach(merged => {
      const [instanceId, portId] = merged.getAttribute('data-merge-key').split(':');
      const pos = getConnectorPosition(instanceId, portId);
      
      if (pos) {
        const circle = merged.querySelector('circle');
        const text = merged.querySelector('text');
        if (circle) {
          circle.setAttribute('cx', pos.x);
          circle.setAttribute('cy', pos.y);
        }
        if (text) {
          text.setAttribute('x', pos.x);
          text.setAttribute('y', pos.y + 4);
        }
      }
    });
  }
  
   
  function reorderConnectorCircles(instanceA, portA, instanceB, portB) {
    createMergedConnector(instanceA, portA, instanceB, portB);
  }
  
  function updateOverlayPositions() {
    updateMergedConnectorPositions();
  }
  
  function removeConnectorOverlay(instanceId, portId) {
    removeMergedConnector(instanceId, portId);
  }

   
   
   
  
  



  function updateConnectorVisuals() {
    components.forEach((comp, instanceId) => {
      const groupData = window.currentGroups?.[instanceId];
      if (!groupData?.groupEl) return;
      
      const element = groupData.groupEl;
      
       
      comp.connectors.forEach(conn => {
        const connCircle = element.querySelector(`.conn[data-conn-id="${conn.id}"]`);
        const connGroup = connCircle?.closest('.connector-group');
        const connLabel = connGroup?.querySelector('.conn-label');
        
        if (connCircle) {
           
          connCircle.classList.remove('connected', 'partial', 'multi-free', 'nearby');
          if (connGroup) connGroup.classList.remove('connected', 'partial', 'multi-free');
          
           
          const state = getConnectorState(instanceId, conn.id);
          removeConnectorOverlay(instanceId, conn.id);
          
          if (state === 'connected') {
             
            connCircle.classList.add('connected');
            if (connGroup) connGroup.classList.add('connected');
            if (connLabel) connLabel.style.display = '';
          } else {
             
            if (connGroup) connGroup.classList.remove('connected', 'partial');
            if (connLabel) connLabel.style.display = '';
          }
        }
      });
    });
  }

  


  function highlightNearbyConnectors(nearbyList) {
     
    document.querySelectorAll('.conn').forEach(circle => {
      const instanceId = circle.closest('g[data-ref]')?.getAttribute('data-ref');
      const connId = circle.getAttribute('data-conn-id');
      
      const state = getConnectorState(instanceId, connId);
      const connGroup = circle.closest('.connector-group');
      
       
      circle.classList.remove('connected', 'partial', 'multi-free', 'nearby');
      if (connGroup) connGroup.classList.remove('connected', 'partial', 'multi-free');
      
       
      if (state === 'connected') {
        circle.classList.add('connected');
        if (connGroup) connGroup.classList.add('connected');
      }
    });
    
     
    nearbyList.forEach(nearby => {
       
      const myGroup = document.querySelector(`g[data-ref="${dragState.instanceId}"]`);
      if (myGroup) {
        const myConn = myGroup.querySelector(`.conn[data-conn-id="${nearby.myPort}"]`);
        if (myConn) {
          myConn.classList.add('nearby');
        }
      }
      
       
      const targetGroup = document.querySelector(`g[data-ref="${nearby.targetInstance}"]`);
      if (targetGroup) {
        const targetConn = targetGroup.querySelector(`.conn[data-conn-id="${nearby.targetPort}"]`);
        if (targetConn) {
          targetConn.classList.add('nearby');
        }
      }
    });
  }

   
   
   
  
  


  function updateSidePanel() {
    console.log('[DockingEngine] updateSidePanel called');
    const panel = document.getElementById('connectorInfoPanel');
    if (!panel) {
      console.log('[DockingEngine] connectorInfoPanel not found in DOM');
      return;
    }
    
    let html = '<h4 style="margin: 0 0 12px 0; font-size: 14px; color: #6366f1;">Konektory</h4>';
    
     
    const selectedId = window.selectedId;
    console.log('[DockingEngine] window.selectedId =', selectedId);
    console.log('[DockingEngine] Registered components:', Array.from(components.keys()));
    
    if (!selectedId) {
      html += '<p style="color: #6b7280; font-size: 13px;">Vyberte komponentu</p>';
      panel.innerHTML = html;
      return;
    }
    
     
    let comp = components.get(selectedId);
    console.log('[DockingEngine] Component from Map:', comp);
    
     
    if (!comp && window.currentGroups && window.currentGroups[selectedId]) {
      console.log('[DockingEngine] Trying to register from currentGroups');
      const groupData = window.currentGroups[selectedId];
      const compRef = groupData.meta?.ref;
      console.log('[DockingEngine] compRef:', compRef);
       
      if (window.catalog && window.catalog.components) {
        const compDef = window.catalog.components.find(c => c.id === compRef);
        console.log('[DockingEngine] compDef from catalog:', compDef);
        if (compDef && compDef.connectors) {
          registerComponent(selectedId, compDef);
          comp = components.get(selectedId);
        }
      }
    }
    
    if (!comp || !comp.connectors || comp.connectors.length === 0) {
      html += '<p style="color: #6b7280; font-size: 13px;">Komponenta nemá konektory</p>';
      panel.innerHTML = html;
      return;
    }
    
    html += `<div style="margin-bottom: 8px; font-weight: 600; color: #1f2937;">${comp.name}</div>`;
    
    comp.connectors.forEach(conn => {
      const state = getConnectorState(selectedId, conn.id);
      const connectionCount = conn.connections.length;
      
       
      const badgeClass = state === 'connected' ? 'connected' : 'free';
      
      html += `
        <div class="connector-item ${badgeClass}">
          <div style="display: flex; align-items: center; gap: 10px; flex: 1; min-width: 0;">
            <span class="conn-badge">${conn.id}</span>
            <div style="flex: 1; min-width: 0;">
              <div style="font-weight: 600; color: #1f2937; font-size: 13px;">Konektor ${conn.id}</div>
              ${connectionCount > 0 ? `
                <div style="font-size: 11px; color: #6b7280; margin-top: 2px;">
                  ${conn.connections.map(c => {
                    const connectedComp = components.get(c.instance);
                    return `<span style="word-break: break-word;">→ ${connectedComp?.name || c.instance}</span>`;
                  }).join('<br>')}
                </div>
              ` : `
                <div style="font-size: 11px; color: #9ca3af; margin-top: 2px;">Volný</div>
              `}
            </div>
          </div>
          ${connectionCount > 0 ? `
            <div style="display: flex; flex-direction: column; gap: 4px;">
              ${conn.connections.map(c => `
                <button class="disconnect-btn" onclick="window.DockingEngine.disconnectPort('${selectedId}', '${conn.id}', '${c.instance}', '${c.port}')" title="Odpojit ${components.get(c.instance)?.name || c.instance}">
                  <svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M18 6L6 18M6 6l12 12"/>
                  </svg>
                </button>
              `).join('')}
            </div>
          ` : ''}
        </div>
      `;
    });
    
    panel.innerHTML = html;
    console.log(`[DockingEngine] Panel updated for ${selectedId}, ${comp.connectors.length} connectors`);
  }

   
   
   
  
  function onDragStart(instanceId) {
    dragState = {
      active: true,
      instanceId: instanceId,
      startPos: { ...window.currentGroups?.[instanceId]?.meta?.at },
      lastPos: { ...window.currentGroups?.[instanceId]?.meta?.at },
      nearbyConnectors: []
    };
    
    updateConnectorVisuals();
    console.log(`[DockingEngine] Drag start: ${instanceId}`);
  }

  function onDragMove(instanceId, currentPosition) {
    if (!dragState.active || dragState.instanceId !== instanceId) return;
    
     
    const nearby = findNearbyConnectors(instanceId, currentPosition);
    dragState.nearbyConnectors = nearby;
    
     
    highlightNearbyConnectors(nearby);
    
     
    const lastPos = dragState.lastPos || currentPosition;
    const deltaX = currentPosition.x - lastPos.x;
    const deltaY = currentPosition.y - lastPos.y;
    
    if (deltaX !== 0 || deltaY !== 0) {
      moveConnectedTree(instanceId, deltaX, deltaY);
    }
    
     
    updateOverlayPositions();
    
    dragState.lastPos = { ...currentPosition };
  }

  function onDragEnd(instanceId, finalPosition) {
    if (!dragState.active || dragState.instanceId !== instanceId) return;
    
     
    if (dragState.nearbyConnectors.length > 0) {
      const closest = dragState.nearbyConnectors[0];
      if (closest.distance <= CONFIG.SNAP_DISTANCE) {
        executeSnap(instanceId, closest);
      }
    }
    
     
    highlightNearbyConnectors([]);
    
    dragState = {
      active: false,
      instanceId: null,
      startPos: null,
      lastPos: null,
      nearbyConnectors: []
    };
    
    updateConnectorVisuals();
    console.log(`[DockingEngine] Drag end: ${instanceId}`);
  }

   
   
   
  
  function playSnapSound() {
    try {
      const audioCtx = new (window.AudioContext || window.webkitAudioContext)();
      const oscillator = audioCtx.createOscillator();
      const gainNode = audioCtx.createGain();
      
      oscillator.connect(gainNode);
      gainNode.connect(audioCtx.destination);
      
      oscillator.frequency.value = 600;
      oscillator.type = 'sine';
      
      gainNode.gain.setValueAtTime(0.2, audioCtx.currentTime);
      gainNode.gain.exponentialRampToValueAtTime(0.01, audioCtx.currentTime + 0.08);
      
      oscillator.start(audioCtx.currentTime);
      oscillator.stop(audioCtx.currentTime + 0.08);
    } catch (e) {
       
    }
  }

   
   
   
  
  function exportConnectionGraph() {
    const nodes = [];
    components.forEach((comp, instanceId) => {
      nodes.push({
        instanceId,
        componentId: comp.componentId,
        zIndex: comp.zIndex,
        connectors: comp.connectors.map(c => ({
          id: c.id,
          capacity: c.capacity,
          connections: c.connections,
           
          connected: c.connected,
          connectedPort: c.connectedPort
        }))
      });
    });
    
    const edges = [];
    connections.forEach((conn, key) => {
      edges.push({
        key,
        from: conn.from,
        to: conn.to
      });
    });
    
    return { nodes, edges };
  }

  function importConnectionGraph(data) {
    if (!data) return;
    
     
    connections.clear();
    
     
    components.forEach(comp => {
      comp.connectors.forEach(conn => {
        conn.connections = [];
        conn.connected = null;
        conn.connectedPort = null;
      });
    });
    
     
    (data.edges || []).forEach(edge => {
      connections.set(edge.key, {
        from: edge.from,
        to: edge.to
      });
      
       
      const compA = components.get(edge.from.instance);
      const compB = components.get(edge.to.instance);
      
      if (compA) {
        const connA = compA.connectors.find(c => c.id === edge.from.port);
        if (connA) {
          connA.connections.push({ instance: edge.to.instance, port: edge.to.port });
          connA.connected = edge.to.instance;
          connA.connectedPort = edge.to.port;
        }
      }
      
      if (compB) {
        const connB = compB.connectors.find(c => c.id === edge.to.port);
        if (connB) {
          connB.connections.push({ instance: edge.from.instance, port: edge.from.port });
          connB.connected = edge.from.instance;
          connB.connectedPort = edge.from.port;
        }
      }
    });
    
     
    reorderByZIndex();
    
    updateConnectorVisuals();
    updateSidePanel();
  }

   
   
   
  
  function init() {
     
    setTimeout(() => {
      const paramsBox = document.getElementById('parametersBox');
      if (paramsBox && !document.getElementById('connectorInfoPanel')) {
        const panel = document.createElement('div');
        panel.id = 'connectorInfoPanel';
        panel.style.cssText = 'margin-top: 16px; padding-top: 16px; border-top: 1px solid #e5e7eb;';
        paramsBox.appendChild(panel);
      }
      updateSidePanel();
    }, 1000);
  }

   
   
   
  
  const DockingEngine = {
    CONFIG,
    
     
    registerComponent,
    unregisterComponent,
    
     
    createConnection,
    disconnect,
    disconnectPort,
    disconnectAll,
    getConnectedTree,
    
     
    hasCapacity,
    isFullyConnected,
    getConnectorState,
    
     
    reorderByZIndex,
    
     
    onDragStart,
    onDragMove,
    onDragEnd,
    
     
    updateConnectorVisuals,
    updateSidePanel,
    highlightNearbyConnectors,
    updateOverlayPositions,
    
     
    exportConnectionGraph,
    importConnectionGraph,
    
     
    get components() { return components; },
    get connections() { return connections; },
    get dragState() { return dragState; },
    
     
    init
  };

  global.DockingEngine = DockingEngine;
  
   
  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', init);
  } else {
    init();
  }

  console.log('[DockingEngine] v3.0 loaded - multi-connector and z-index support');

})(window);
