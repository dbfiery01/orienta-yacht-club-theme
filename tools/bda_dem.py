"""NOAA NCEI Bermuda 1 arc-second coastal DEM (bermuda_1_msl_2013.nc, ~30 m
points) for the own chart and soundings around Bermuda, in place of ETOPO's
coarse grid there. Brad 2026-12-31: use the best free source for Bermuda.

Source: https://www.ngdc.noaa.gov/thredds/fileServer/regional/bermuda_1_msl_2013.nc
(US government data, no restrictions; built for tsunami modelling from south
coast lidar, 2 m multibeam grids and digitized Admiralty chart soundings; NOAA
says not for navigation). Heights are metres above Mean Sea Level; the chart
shows depths below low water, so MSL_ABOVE_LOW is taken off (NOAA tide station
2695540, Bermuda Esso Pier).
"""
import numpy as np

BOX = (32.15, -65.06, 32.55, -64.51)      # the DEM's extent (S, W, N, E)
# Harrington Sound (~20 m deep) has no survey in the DEM: land heights inside
# with a false shallow ramp at its edges, so it's left as plain water
NO_SURVEY = [(32.317, -64.745, 32.344, -64.702)]
MSL_ABOVE_LOW = 0.407                     # m, MSL 1.446 - MLLW 1.039 at NOAA station 2695540 (datums accepted 2021)


def load(path):
    """lat (S→N), lon, depth below low water in m (positive = water, nan = no data)"""
    try:
        from scipy.io import netcdf_file
        f = netcdf_file(path, 'r', mmap=False)
    except Exception:
        import netCDF4
        f = netCDF4.Dataset(path)
    v = f.variables
    la = 'lat' if 'lat' in v else 'latitude'
    lo = 'lon' if 'lon' in v else 'longitude'
    zk = 'Band1' if 'Band1' in v else 'z'
    lat = np.array(v[la][:], dtype=float)
    lon = np.array(v[lo][:], dtype=float)
    z = np.array(v[zk][:], dtype=np.float32)
    f.close()
    # no data: the fill value, and exactly 0 m, which the DEM has where no survey
    # reached (Harrington Sound, ~20 m deep, is all 0 there; some shore edges too)
    z[(z < -9e4) | ~np.isfinite(z) | (np.abs(z) < 0.02)] = np.nan
    if lat[0] > lat[-1]:
        lat, z = lat[::-1], z[::-1]
    for s_, w_, n_, e_ in NO_SURVEY:
        z[np.ix_((lat >= s_) & (lat <= n_), (lon >= w_) & (lon <= e_))] = np.nan
    return lat, lon, (-z - MSL_ABOVE_LOW).astype(np.float32)


def sample(grid, lats, lons):
    """depth at each lat (rows) x lon (cols), nearest point; nan outside the DEM"""
    lat, lon, d = grid
    fy = (np.asarray(lats) - lat[0]) / (lat[1] - lat[0])
    fx = (np.asarray(lons) - lon[0]) / (lon[1] - lon[0])
    iy = np.round(fy).astype(int)
    ix = np.round(fx).astype(int)
    oky = (iy >= 0) & (iy < len(lat))
    okx = (ix >= 0) & (ix < len(lon))
    out = d[np.clip(iy, 0, len(lat) - 1)[:, None], np.clip(ix, 0, len(lon) - 1)[None, :]]
    return np.where(oky[:, None] & okx[None, :], out, np.nan)
