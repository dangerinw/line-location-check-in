import React from 'react';

const Map = ({ latitude, longitude }) => {
  const mapSrc = `https://maps.google.com/maps?q=${latitude},${longitude}&hl=es&z=16&output=embed`;

  return (
    <div style={{ height: '500px', width: '100%' }}>
      <iframe
        style={{
          borderRadius: '16px',
          boxShadow: 'rgba(0, 0, 0, 0.35) 0px 5px 15px',
        }}
        width="100%"
        height="100%"
        frameBorder="0"
        scrolling="no"
        marginHeight="0"
        marginWidth="0"
        src={mapSrc}
        title="Google Map"
      ></iframe>

    </div>
  );
};

export default Map;
